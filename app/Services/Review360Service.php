<?php

namespace App\Services;

use App\Enums\Review360Relation;
use App\Enums\Review360Status;
use App\Exceptions\BusinessRuleException;
use App\Models\Employee;
use App\Models\Review360Cycle;
use App\Models\Review360Participant;
use App\Models\Review360Rater;
use App\Models\Setting;
use App\Models\User;
use App\Notifications\Review360Assigned;
use App\Notifications\Review360ResultPublished;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Penilaian 360 derajat: karyawan dinilai atasan, rekan satu tim, bawahan, dan departemen terkait, supaya hasilnya
 * tidak bergantung pada pendapat satu atasan saja.
 *
 * - HRD menjalankan putaran dan memilih/menyetujui penilai (sistem memberi usulan otomatis dari struktur atasan).
 * - Tidak ada yang menilai dirinya sendiri, dan satu orang hanya masuk satu kelompok penilai untuk karyawan yang sama.
 * - Nilai per orang tidak pernah ditampilkan ke siapa pun. Yang tampil hanya rata-rata per kelompok, dan kelompok selain
 *   atasan baru tampil bila jumlah penilai yang sudah mengisi mencapai minimal (bawaan 3). Kelompok yang belum cukup
 *   tidak ikut dihitung dan bobotnya dibagi ke kelompok lain.
 * - Hasil tidak mengubah gaji atau payroll secara otomatis.
 */
class Review360Service
{
    /**
     * Label hasil untuk skor akhir skala 1–5.
     *
     * @var array<string, float>
     */
    public const BANDS = [
        'Sangat baik' => 4.5,
        'Baik' => 3.75,
        'Cukup' => 3.0,
        'Kurang' => 2.0,
        'Sangat kurang' => 0.0,
    ];

    /**
     * Aturan yang berlaku sekarang (diubah Tim IT di halaman Aturan Penilaian 360).
     *
     * @return array{weights: array<string, float>, min_raters: int, questions: list<string>}
     */
    public static function currentRules(): array
    {
        $stored = (array) Setting::get('review360.weights');
        $weights = [];

        foreach (Review360Relation::cases() as $relation) {
            $weights[$relation->value] = (float) ($stored[$relation->value] ?? 0);
        }

        return [
            'weights' => $weights,
            'min_raters' => max(1, (int) Setting::get('review360.min_raters')),
            'questions' => array_values(array_filter(array_map(fn ($question): string => trim((string) $question), (array) Setting::get('review360.questions')))),
        ];
    }

    /**
     * @param  array<string, float|int|string|null>  $weights
     */
    public static function validateWeights(array $weights): ?string
    {
        $total = 0.0;

        foreach (Review360Relation::cases() as $relation) {
            $weight = (float) ($weights[$relation->value] ?? 0);

            if ($weight < 0) {
                return 'Bobot tidak boleh minus.';
            }

            $total += $weight;
        }

        return abs($total - 100) < 0.001 ? null : 'Total bobot semua kelompok harus tepat 100%, sekarang '.rtrim(rtrim(number_format($total, 2, ',', ''), '0'), ',').'%.';
    }

    public static function label(?float $score): ?string
    {
        if ($score === null) {
            return null;
        }

        foreach (self::BANDS as $label => $minimum) {
            if ($score >= $minimum) {
                return $label;
            }
        }

        return 'Sangat kurang';
    }

    public static function canManage(User $user): bool
    {
        return $user->isHrd();
    }

    public static function seesAllResults(User $user): bool
    {
        return $user->isHrd() || $user->hasRole(User::ROLE_DIRECTOR);
    }

    /**
     * HRD dan Direksi melihat semua hasil (tetap hanya rata-rata kelompok). Karyawan melihat hasilnya sendiri setelah terbit.
     */
    public static function canViewResult(User $user, Review360Participant $participant): bool
    {
        if (self::seesAllResults($user)) {
            return true;
        }

        return $participant->cycle->status === Review360Status::Published
            && $user->employee !== null
            && (int) $user->employee->id === (int) $participant->employee_id;
    }

    public function createCycle(string $name, string $deadline, User $actor): Review360Cycle
    {
        $this->ensure(self::canManage($actor), 'Putaran penilaian 360 dijalankan oleh HRD.');

        $rules = self::currentRules();
        $this->ensure(self::validateWeights($rules['weights']) === null, 'Bobot di Aturan Penilaian 360 belum 100%. Minta Tim IT memperbaikinya.');
        $this->ensure($rules['questions'] !== [], 'Daftar pertanyaan di Aturan Penilaian 360 masih kosong.');
        $this->ensure(trim($name) !== '', 'Isi nama putaran penilaian.');

        return Review360Cycle::query()->create([
            'name' => trim($name),
            'deadline' => $deadline,
            'status' => Review360Status::Draft,
            'weights' => $rules['weights'],
            'min_raters' => $rules['min_raters'],
            'questions' => $rules['questions'],
            'created_by' => $actor->id,
        ]);
    }

    /**
     * Usulan penilai dari struktur atasan: atasan langsung, rekan dengan atasan yang sama, dan bawahan langsung.
     * Departemen terkait dipilih sendiri oleh HRD.
     *
     * @return array<string, list<int>> kelompok => ID karyawan
     */
    public function suggestRaters(Employee $employee): array
    {
        $limit = max(1, (int) Setting::get('review360.max_suggested_per_group'));
        $supervisor = $employee->activeSupervisor();

        $peers = Employee::query()->where('is_active', true)->whereKeyNot($employee->id)
            ->when(
                $employee->supervisor_id !== null,
                fn ($query) => $query->where('supervisor_id', $employee->supervisor_id),
                fn ($query) => $query->where('department_id', $employee->department_id ?? 0),
            )
            ->when($supervisor !== null, fn ($query) => $query->whereKeyNot($supervisor->id))
            ->orderBy('name')->limit($limit)->pluck('id')->all();

        $subordinates = Employee::query()->where('is_active', true)->where('supervisor_id', $employee->id)
            ->orderBy('name')->limit($limit)->pluck('id')->all();

        return [
            Review360Relation::Supervisor->value => $supervisor === null ? [] : [$supervisor->id],
            Review360Relation::Peer->value => array_values(array_diff($peers, $subordinates)),
            Review360Relation::Subordinate->value => $subordinates,
            Review360Relation::Related->value => [],
        ];
    }

    /**
     * Menambahkan karyawan yang dinilai, langsung dengan usulan penilainya.
     *
     * @param  iterable<Employee>  $employees
     * @return int jumlah karyawan yang baru ditambahkan
     */
    public function addParticipants(Review360Cycle $cycle, iterable $employees, User $actor): int
    {
        $this->ensure(self::canManage($actor), 'Hanya HRD yang bisa menambah karyawan yang dinilai.');
        $this->ensure(in_array($cycle->status, [Review360Status::Draft, Review360Status::Open], true), 'Putaran ini sudah ditutup.');

        $added = 0;

        foreach ($employees as $employee) {
            if (! $employee->is_active || $cycle->participants()->where('employee_id', $employee->id)->exists()) {
                continue;
            }

            $participant = $cycle->participants()->create(['employee_id' => $employee->id]);
            $this->setRaters($participant, $this->suggestRaters($employee), $actor);
            $added++;
        }

        return $added;
    }

    /**
     * Menyamakan daftar penilai dengan pilihan HRD. Penilai yang sudah mengisi tidak bisa dihapus.
     *
     * @param  array<string, list<int|string>|null>  $ratersByRelation
     */
    public function setRaters(Review360Participant $participant, array $ratersByRelation, User $actor): void
    {
        $cycle = $participant->cycle;
        $this->ensure(self::canManage($actor), 'Hanya HRD yang bisa memilih penilai.');
        $this->ensure(in_array($cycle->status, [Review360Status::Draft, Review360Status::Open], true), 'Putaran ini sudah ditutup, penilai tidak bisa diubah.');

        $wanted = [];

        foreach (Review360Relation::cases() as $relation) {
            foreach (array_map('intval', (array) ($ratersByRelation[$relation->value] ?? [])) as $employeeId) {
                $this->ensure($employeeId !== (int) $participant->employee_id, 'Karyawan tidak boleh menilai dirinya sendiri.');
                $this->ensure(! array_key_exists($employeeId, $wanted), 'Satu orang hanya boleh masuk satu kelompok penilai: '.Employee::query()->whereKey($employeeId)->value('name').'.');
                $wanted[$employeeId] = $relation;
            }
        }

        $active = Employee::query()->whereKey(array_keys($wanted))->where('is_active', true)->pluck('id')->all();
        $this->ensure(count($active) === count($wanted), 'Penilai harus karyawan yang masih aktif.');

        $newRaterIds = DB::transaction(function () use ($participant, $wanted): array {
            $existing = $participant->raters()->get()->keyBy('rater_employee_id');

            foreach ($existing as $employeeId => $rater) {
                if (array_key_exists($employeeId, $wanted)) {
                    continue;
                }

                $this->ensure(! $rater->isSubmitted(), 'Penilai yang sudah mengisi tidak bisa dihapus: '.$rater->rater->name.'.');
                $rater->delete();
            }

            $created = [];

            foreach ($wanted as $employeeId => $relation) {
                $rater = $existing->get($employeeId);

                if ($rater === null) {
                    $created[] = $participant->raters()->create(['rater_employee_id' => $employeeId, 'relation' => $relation])->rater_employee_id;
                } elseif ($rater->relation !== $relation) {
                    $this->ensure(! $rater->isSubmitted(), 'Kelompok penilai yang sudah mengisi tidak bisa diubah: '.$rater->rater->name.'.');
                    $rater->update(['relation' => $relation]);
                }
            }

            return $created;
        });

        if ($cycle->status === Review360Status::Open && $newRaterIds !== []) {
            $this->notifyRaters($cycle, $newRaterIds);
        }
    }

    public function removeParticipant(Review360Participant $participant, User $actor): void
    {
        $this->ensure(self::canManage($actor), 'Hanya HRD yang bisa menghapus karyawan dari putaran.');
        $this->ensure(in_array($participant->cycle->status, [Review360Status::Draft, Review360Status::Open], true), 'Putaran ini sudah ditutup.');
        $this->ensure(! $participant->raters()->whereNotNull('submitted_at')->exists(), 'Sudah ada penilai yang mengisi, karyawan ini tidak bisa dihapus dari putaran.');

        $participant->delete();
    }

    public function open(Review360Cycle $cycle, User $actor): void
    {
        $this->ensure(self::canManage($actor), 'Hanya HRD yang bisa memulai penilaian.');
        $this->ensure(in_array($cycle->status, [Review360Status::Draft, Review360Status::Closed], true), 'Putaran ini tidak bisa dimulai.');
        $this->ensure($cycle->participants()->exists(), 'Tambahkan karyawan yang dinilai terlebih dahulu.');
        $this->ensure(! $cycle->participants()->doesntHave('raters')->exists(), 'Masih ada karyawan yang belum punya penilai.');

        $firstOpen = $cycle->status === Review360Status::Draft;
        $cycle->update(['status' => Review360Status::Open, 'opened_at' => $cycle->opened_at ?? now(), 'closed_at' => null]);

        if ($firstOpen) {
            $this->notifyRaters($cycle, $cycle->raters()->pluck('rater_employee_id')->unique()->all());
        }
    }

    /**
     * Menyimpan jawaban penilai. Bisa diubah lagi selama putaran masih berjalan.
     *
     * @param  array<int|string, int|string|null>  $answers  nomor pertanyaan (mulai 0) => nilai 1–5
     */
    public function submit(Review360Rater $rater, User $actor, array $answers, ?string $strengths, ?string $improvements): void
    {
        $cycle = $rater->participant->cycle;
        $this->ensure($actor->employee !== null && (int) $actor->employee->id === (int) $rater->rater_employee_id, 'Penilaian ini bukan tugas Anda.');
        $this->ensure($cycle->acceptsAnswers(), 'Putaran penilaian ini sudah tidak menerima jawaban.');

        $clean = [];

        foreach (array_keys($cycle->questions) as $index) {
            $value = $answers[$index] ?? null;
            $this->ensure(is_numeric($value) && (int) $value == $value && (int) $value >= 1 && (int) $value <= 5, 'Beri nilai 1 sampai 5 untuk semua pertanyaan.');
            $clean[$index] = (int) $value;
        }

        $rater->update([
            'answers' => $clean,
            'strengths' => trim((string) $strengths) ?: null,
            'improvements' => trim((string) $improvements) ?: null,
            'submitted_at' => now(),
        ]);
    }

    /**
     * Menutup putaran: tidak ada jawaban baru, skor akhir setiap karyawan dihitung. HRD mengecek dulu sebelum menerbitkan.
     */
    public function close(Review360Cycle $cycle, User $actor): void
    {
        $this->ensure(self::canManage($actor), 'Hanya HRD yang bisa menutup penilaian.');
        $this->ensure($cycle->status === Review360Status::Open, 'Hanya putaran yang sedang diisi yang bisa ditutup.');

        DB::transaction(function () use ($cycle): void {
            $cycle->update(['status' => Review360Status::Closed, 'closed_at' => now()]);

            foreach ($cycle->participants()->with('raters', 'cycle')->get() as $participant) {
                $participant->update(['score' => $this->result($participant)['score']]);
            }
        });
    }

    public function publish(Review360Cycle $cycle, User $actor): void
    {
        $this->ensure(self::canManage($actor), 'Hanya HRD yang bisa menerbitkan hasil.');
        $this->ensure($cycle->status === Review360Status::Closed, 'Tutup putaran terlebih dahulu sebelum menerbitkan hasil.');

        $cycle->update(['status' => Review360Status::Published, 'published_at' => now()]);

        foreach ($cycle->participants()->with('employee.user')->get() as $participant) {
            $participant->employee->user?->notify(new Review360ResultPublished($participant));
        }
    }

    /**
     * Hasil satu karyawan, hanya berupa rata-rata kelompok. Tidak pernah berisi nama atau nilai per penilai.
     *
     * @return array{
     *     score: float|null,
     *     label: string|null,
     *     submitted: int,
     *     total: int,
     *     min_raters: int,
     *     groups: list<array{relation: string, label: string, weight: float, total: int, submitted: int, shown: bool, average: float|null}>,
     *     questions: list<array{question: string, average: float|null}>,
     *     strengths: list<string>,
     *     improvements: list<string>,
     * }
     */
    public function result(Review360Participant $participant): array
    {
        $cycle = $participant->cycle;
        $raters = $participant->relationLoaded('raters') ? $participant->raters : $participant->raters()->get();
        $groups = [];
        $shownRaters = collect();
        $weighted = 0.0;
        $weightUsed = 0.0;

        foreach (Review360Relation::cases() as $relation) {
            $members = $raters->filter(fn (Review360Rater $rater): bool => $rater->relation === $relation);
            $done = $members->filter(fn (Review360Rater $rater): bool => $rater->isSubmitted());
            $minimum = $relation->needsMinimumRaters() ? $cycle->min_raters : 1;
            $weight = (float) ($cycle->weights[$relation->value] ?? 0);
            $shown = $done->count() >= $minimum;
            $average = $shown ? round($done->avg(fn (Review360Rater $rater): float => (float) $rater->average()), 2) : null;

            if ($shown) {
                $shownRaters = $shownRaters->merge($done);

                if ($weight > 0) {
                    $weighted += $average * $weight;
                    $weightUsed += $weight;
                }
            }

            $groups[] = [
                'relation' => $relation->value,
                'label' => $relation->getLabel(),
                'weight' => $weight,
                'total' => $members->count(),
                'submitted' => $done->count(),
                'shown' => $shown,
                'average' => $average,
            ];
        }

        $score = $weightUsed > 0 ? round($weighted / $weightUsed, 2) : null;

        $questions = collect($cycle->questions)->map(function (string $question, int $index) use ($shownRaters): array {
            $values = $shownRaters->map(fn (Review360Rater $rater): ?int => isset($rater->answers[$index]) ? (int) $rater->answers[$index] : null)->filter(fn (?int $value): bool => $value !== null);

            return ['question' => $question, 'average' => $values->isEmpty() ? null : round($values->avg(), 2)];
        })->values()->all();

        // Diurutkan menurut abjad, bukan urutan masuk, supaya tidak bisa ditebak siapa yang menulis.
        $comments = fn (string $field): array => $shownRaters->pluck($field)->filter(fn (?string $text): bool => trim((string) $text) !== '')->sort()->values()->all();

        return [
            'score' => $score,
            'label' => self::label($score),
            'submitted' => $raters->filter(fn (Review360Rater $rater): bool => $rater->isSubmitted())->count(),
            'total' => $raters->count(),
            'min_raters' => $cycle->min_raters,
            'groups' => $groups,
            'questions' => $questions,
            'strengths' => $comments('strengths'),
            'improvements' => $comments('improvements'),
        ];
    }

    /**
     * Tugas menilai milik karyawan ini pada putaran yang sedang berjalan.
     *
     * @return Collection<int, Review360Rater>
     */
    public function openTasksFor(Employee $employee): Collection
    {
        return Review360Rater::query()
            ->where('rater_employee_id', $employee->id)
            ->whereHas('participant.cycle', fn ($query) => $query->where('status', Review360Status::Open))
            ->with(['participant.employee.department', 'participant.employee.position', 'participant.cycle'])
            ->orderByRaw('submitted_at is not null')
            ->orderBy('id')
            ->get();
    }

    /**
     * @param  list<int>  $employeeIds
     */
    private function notifyRaters(Review360Cycle $cycle, array $employeeIds): void
    {
        Employee::query()->whereKey($employeeIds)->with('user')->get()->each(function (Employee $employee) use ($cycle): void {
            $count = $cycle->raters()->where('rater_employee_id', $employee->id)->whereNull('submitted_at')->count();

            if ($count > 0) {
                $employee->user?->notify(new Review360Assigned($cycle, $count));
            }
        });
    }

    private function ensure(bool $condition, string $message): void
    {
        if (! $condition) {
            throw new BusinessRuleException($message);
        }
    }
}
