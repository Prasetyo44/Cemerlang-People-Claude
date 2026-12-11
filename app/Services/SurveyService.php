<?php

namespace App\Services;

use App\Enums\SurveyStatus;
use App\Exceptions\BusinessRuleException;
use App\Filament\Resources\Surveys\SurveyResource;
use App\Models\Department;
use App\Models\Employee;
use App\Models\Setting;
use App\Models\Survey;
use App\Models\SurveyParticipation;
use App\Models\SurveyResponse;
use App\Models\User;
use App\Notifications\ActivityNotice;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;

/**
 * Survei anonim: HRD menyusun pertanyaan dan membuka survei, karyawan mengisi sekali, HRD/Direksi melihat rekap.
 * Jawaban disimpan tanpa nama dan tanpa jam; daftar yang sudah mengisi disimpan terpisah hanya untuk mencegah isi dua kali.
 * Rekap baru tampil bila pengisi minimal survey.min_responses, begitu juga rincian per departemen.
 */
class SurveyService
{
    public static function canManage(?User $user): bool
    {
        return $user?->isHrd() ?? false;
    }

    public static function canSeeResults(?User $user): bool
    {
        return self::canManage($user) || ($user?->hasRole(User::ROLE_DIRECTOR) ?? false);
    }

    public static function minResponses(): int
    {
        return max(1, (int) Setting::get('survey.min_responses'));
    }

    /**
     * @param  array{title: string, description?: string|null, questions: array<int, array{text: string, type: string, options?: string|array<int, string>|null}>, department_ids?: array<int, int|string>|null, closes_on?: string|null}  $data
     */
    public function save(?Survey $survey, array $data, User $actor): Survey
    {
        $this->ensure(self::canManage($actor), 'Survei disusun oleh HRD.');
        $this->ensure($survey === null || $survey->status === SurveyStatus::Draft, 'Survei yang sudah dibuka tidak bisa diubah pertanyaannya.');
        $this->ensure(mb_strlen(trim($data['title'])) >= 5, 'Tulis judul survei minimal 5 huruf.');

        $questions = collect($data['questions'] ?? [])->map(function (array $question): array {
            $options = is_array($question['options'] ?? null) ? $question['options'] : explode("\n", (string) ($question['options'] ?? ''));

            return [
                'text' => trim((string) $question['text']),
                'type' => in_array($question['type'] ?? null, [Survey::TYPE_SCALE, Survey::TYPE_CHOICE, Survey::TYPE_TEXT], true) ? $question['type'] : Survey::TYPE_SCALE,
                'options' => array_values(array_filter(array_map(fn ($option): string => mb_substr(trim((string) $option), 0, 100), $options))),
            ];
        })->filter(fn (array $question): bool => $question['text'] !== '')->values();

        $this->ensure($questions->isNotEmpty(), 'Tambahkan minimal satu pertanyaan.');
        $this->ensure($questions->count() <= 30, 'Paling banyak 30 pertanyaan.');
        $this->ensure($questions->every(fn (array $question): bool => $question['type'] !== Survey::TYPE_CHOICE || count($question['options']) >= 2), 'Pertanyaan pilihan butuh minimal 2 pilihan jawaban (satu per baris).');

        $attributes = [
            'title' => trim($data['title']),
            'description' => filled($data['description'] ?? null) ? trim($data['description']) : null,
            'questions' => $questions->all(),
            'department_ids' => array_values(array_map('intval', array_filter((array) ($data['department_ids'] ?? [])))) ?: null,
            'closes_on' => filled($data['closes_on'] ?? null) ? $data['closes_on'] : null,
        ];

        if ($survey === null) {
            $survey = Survey::query()->create([...$attributes, 'status' => SurveyStatus::Draft, 'created_by_user_id' => $actor->id]);
            activity()->performedOn($survey)->causedBy($actor)->log('Survei dibuat');
        } else {
            $survey->update($attributes);
        }

        return $survey;
    }

    public function open(Survey $survey, User $actor): void
    {
        $this->ensure(self::canManage($actor), 'Survei dibuka oleh HRD.');
        $this->ensure($survey->status === SurveyStatus::Draft, 'Survei ini sudah pernah dibuka.');
        $this->ensure($survey->closes_on === null || ! $survey->closes_on->isBefore(today()), 'Tanggal tutup sudah lewat. Ubah dulu tanggalnya.');

        $survey->update(['status' => SurveyStatus::Open, 'opened_at' => now()]);
        activity()->performedOn($survey)->causedBy($actor)->log('Survei dibuka');

        $users = $this->targets($survey)->map(fn (Employee $employee): ?User => $employee->user)->filter(fn (?User $user): bool => $user !== null && $user->is_active);
        Notification::send($users, new ActivityNotice(
            'Survei baru: '.$survey->title,
            'Jawaban Anda anonim, nama tidak disimpan.'.($survey->closes_on ? ' Diisi sampai '.$survey->closes_on->translatedFormat('j F Y').'.' : ''),
            SurveyResource::getUrl('view', ['record' => $survey]),
            'heroicon-o-chat-bubble-left-right',
        ));
    }

    public function close(Survey $survey, ?User $actor): void
    {
        $this->ensure($actor === null || self::canManage($actor), 'Survei ditutup oleh HRD.');
        $this->ensure($survey->status === SurveyStatus::Open, 'Survei ini tidak sedang dibuka.');

        $survey->update(['status' => SurveyStatus::Closed, 'closed_at' => now()]);
        $log = activity()->performedOn($survey);
        ($actor !== null ? $log->causedBy($actor) : $log)->log('Survei ditutup');
    }

    /**
     * Tutup otomatis survei yang tanggal tutupnya sudah lewat (dipanggil tiap malam).
     */
    public function closeExpired(): int
    {
        $surveys = Survey::query()->where('status', SurveyStatus::Open)->whereNotNull('closes_on')->whereDate('closes_on', '<', today())->get();
        $surveys->each(fn (Survey $survey) => $this->close($survey, null));

        return $surveys->count();
    }

    public function isTarget(Survey $survey, ?Employee $employee): bool
    {
        if ($employee === null || ! $employee->is_active) {
            return false;
        }

        $departments = (array) $survey->department_ids;

        return $departments === [] || in_array($employee->department_id, $this->expandDepartments($departments), true);
    }

    public function hasAnswered(Survey $survey, Employee $employee): bool
    {
        return SurveyParticipation::query()->where('survey_id', $survey->id)->where('employee_id', $employee->id)->exists();
    }

    /**
     * Survei terbuka untuk karyawan ini yang belum ia isi.
     *
     * @return Collection<int, Survey>
     */
    public function openFor(Employee $employee): Collection
    {
        return Survey::query()->where('status', SurveyStatus::Open)->latest('opened_at')->get()
            ->filter(fn (Survey $survey): bool => $this->isTarget($survey, $employee) && ! $this->hasAnswered($survey, $employee))
            ->values();
    }

    /**
     * @param  array<int|string, mixed>  $answers  urut sesuai pertanyaan
     */
    public function answer(Survey $survey, Employee $employee, array $answers): void
    {
        $this->ensure($survey->status === SurveyStatus::Open, 'Survei ini sudah ditutup.');
        $this->ensure($this->isTarget($survey, $employee), 'Survei ini bukan untuk departemen Anda.');
        $this->ensure(! $this->hasAnswered($survey, $employee), 'Anda sudah mengisi survei ini. Terima kasih!');

        $clean = [];

        foreach ((array) $survey->questions as $index => $question) {
            $value = $answers[$index] ?? null;

            $clean[] = match ($question['type']) {
                Survey::TYPE_SCALE => $this->scale($value, $index),
                Survey::TYPE_CHOICE => $this->choice($value, $question['options'], $index),
                default => filled($value) ? mb_substr(trim((string) $value), 0, 1000) : null,
            };
        }

        DB::transaction(function () use ($survey, $employee, $clean): void {
            SurveyParticipation::query()->create(['survey_id' => $survey->id, 'employee_id' => $employee->id, 'submitted_on' => today()]);
            SurveyResponse::query()->create(['survey_id' => $survey->id, 'department_id' => $employee->department_id, 'answers' => $clean]);
        });
    }

    /**
     * Rekap survei. Bila pengisi kurang dari batas minimal, hanya jumlahnya yang ditampilkan.
     *
     * @return array{responses: int, targets: int, shown: bool, minimum: int, questions: list<array<string, mixed>>, departments: list<array{name: string, responses: int, average: float|null}>}
     */
    public function results(Survey $survey, ?int $departmentId = null): array
    {
        $minimum = self::minResponses();
        $responses = $survey->responses()->get();
        $filtered = $departmentId !== null ? $responses->whereIn('department_id', $this->expandDepartments([$departmentId])) : $responses;
        $shown = $filtered->count() >= $minimum;

        $questions = [];

        foreach ((array) $survey->questions as $index => $question) {
            $values = $filtered->map(fn (SurveyResponse $response): mixed => ((array) $response->answers)[$index] ?? null)->filter(fn ($value): bool => $value !== null && $value !== '');
            $row = ['text' => $question['text'], 'type' => $question['type'], 'answered' => $values->count()];

            if ($shown) {
                $row += match ($question['type']) {
                    Survey::TYPE_SCALE => [
                        'average' => $values->isEmpty() ? null : round($values->avg(), 2),
                        'distribution' => collect(range(1, 5))->mapWithKeys(fn (int $score): array => [$score => $values->filter(fn ($value): bool => (int) $value === $score)->count()])->all(),
                    ],
                    Survey::TYPE_CHOICE => ['counts' => collect($question['options'])->mapWithKeys(fn (string $option): array => [$option => $values->filter(fn ($value): bool => $value === $option)->count()])->all()],
                    default => ['texts' => $values->shuffle()->values()->all()],
                };
            }

            $questions[] = $row;
        }

        $scaleIndexes = collect((array) $survey->questions)->filter(fn (array $question): bool => $question['type'] === Survey::TYPE_SCALE)->keys();
        $departments = $departmentId !== null ? [] : $responses->groupBy('department_id')
            ->filter(fn (Collection $group): bool => $group->count() >= $minimum)
            ->map(function (Collection $group, $id) use ($scaleIndexes): array {
                $scores = $group->flatMap(fn (SurveyResponse $response): array => $scaleIndexes->map(fn (int $index): mixed => ((array) $response->answers)[$index] ?? null)->filter()->all());

                return ['name' => Department::query()->whereKey($id)->value('name') ?? 'Tanpa departemen', 'responses' => $group->count(), 'average' => $scores->isEmpty() ? null : round($scores->avg(), 2)];
            })->sortBy('name')->values()->all();

        return [
            'responses' => $filtered->count(),
            'targets' => $departmentId === null ? $this->targets($survey)->count() : 0,
            'shown' => $shown,
            'minimum' => $minimum,
            'questions' => $questions,
            'departments' => $departments,
        ];
    }

    /**
     * @return Collection<int, Employee>
     */
    public function targets(Survey $survey): Collection
    {
        $query = Employee::query()->where('is_active', true)->with('user');
        $departments = (array) $survey->department_ids;

        if ($departments !== []) {
            $query->whereIn('department_id', $this->expandDepartments($departments));
        }

        return $query->get();
    }

    /**
     * Departemen terpilih beserta sub-departemennya.
     *
     * @param  array<int, int|string>  $ids
     * @return list<int>
     */
    private function expandDepartments(array $ids): array
    {
        $all = Department::query()->get(['id', 'parent_id']);
        $result = array_values(array_map('intval', $ids));

        for ($index = 0; $index < count($result); $index++) {
            foreach ($all->where('parent_id', $result[$index]) as $child) {
                if (! in_array($child->id, $result, true)) {
                    $result[] = $child->id;
                }
            }
        }

        return $result;
    }

    private function scale(mixed $value, int $index): int
    {
        $this->ensure(is_numeric($value) && (int) $value >= 1 && (int) $value <= 5, 'Jawab pertanyaan nomor '.($index + 1).' dengan nilai 1 sampai 5.');

        return (int) $value;
    }

    /**
     * @param  list<string>  $options
     */
    private function choice(mixed $value, array $options, int $index): string
    {
        $this->ensure(is_string($value) && in_array($value, $options, true), 'Pilih jawaban untuk pertanyaan nomor '.($index + 1).'.');

        return $value;
    }

    private function ensure(bool $condition, string $message): void
    {
        if (! $condition) {
            throw new BusinessRuleException($message);
        }
    }
}
