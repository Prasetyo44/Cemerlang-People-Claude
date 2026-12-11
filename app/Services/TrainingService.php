<?php

namespace App\Services;

use App\Enums\DocumentType;
use App\Enums\PositionLevel;
use App\Enums\TrainingAttendance;
use App\Enums\TrainingStatus;
use App\Exceptions\BusinessRuleException;
use App\Models\Employee;
use App\Models\EmployeeDocument;
use App\Models\Setting;
use App\Models\Training;
use App\Models\TrainingParticipant;
use App\Models\User;
use App\Notifications\ActivityNotice;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Pelatihan karyawan: HRD merencanakan, menambah peserta, mencatat kehadiran dan hasil, lalu mengunggah sertifikat.
 * Sertifikat disimpan sebagai dokumen karyawan, jadi pengingat "sertifikat habis berlaku" ikut berjalan otomatis.
 */
class TrainingService
{
    public const MAX_PARTICIPANTS = 300;

    public static function canManage(?User $user): bool
    {
        return $user?->isHrd() ?? false;
    }

    /**
     * Direksi melihat semua pelatihan; Kepala ke atas melihat pelatihan yang diikuti timnya.
     */
    public static function canView(?User $user): bool
    {
        if ($user === null) {
            return false;
        }

        return self::canManage($user)
            || $user->hasRole(User::ROLE_DIRECTOR)
            || ($user->employee?->positionLevel()->value ?? 0) >= PositionLevel::Kepala->value;
    }

    /**
     * @param  Builder<Training>  $query
     * @return Builder<Training>
     */
    public static function scopeVisibleTo(Builder $query, User $user): Builder
    {
        if (self::canManage($user) || $user->hasRole(User::ROLE_DIRECTOR)) {
            return $query;
        }

        return $query->whereHas('participants', fn (Builder $participants) => $participants->whereIn('employee_id', $user->visibleEmployeeIds()));
    }

    /**
     * @param  array{title: string, type: string, provider?: ?string, location?: ?string, starts_on: string, ends_on: string, start_time?: ?string, hours: float|int|string, certificate_valid_months?: int|string|null, description?: ?string}  $data
     */
    public function create(array $data, User $actor): Training
    {
        $this->ensure(self::canManage($actor), 'Pelatihan diatur oleh HRD.');
        $this->ensure(CarbonImmutable::parse($data['ends_on'])->greaterThanOrEqualTo(CarbonImmutable::parse($data['starts_on'])), 'Tanggal selesai tidak boleh sebelum tanggal mulai.');

        $training = Training::query()->create([
            ...$data,
            'certificate_valid_months' => ($data['certificate_valid_months'] ?? null) ?: null,
            'status' => TrainingStatus::Planned,
            'created_by_user_id' => $actor->id,
        ]);

        activity()->performedOn($training)->causedBy($actor)->log('Pelatihan dibuat');

        return $training;
    }

    /**
     * @param  list<int>  $employeeIds
     */
    public function addParticipants(Training $training, array $employeeIds, User $actor): int
    {
        $this->ensure(self::canManage($actor), 'Peserta pelatihan diatur oleh HRD.');
        $this->ensure($training->status === TrainingStatus::Planned, 'Peserta hanya bisa ditambah selama pelatihan masih direncanakan.');

        $existing = $training->participants()->pluck('employee_id')->all();
        $employees = Employee::query()->where('is_active', true)->whereKey($employeeIds)->whereNotIn('id', $existing)->with('user')->get();
        $this->ensure(count($existing) + $employees->count() <= self::MAX_PARTICIPANTS, 'Satu pelatihan paling banyak '.self::MAX_PARTICIPANTS.' peserta.');

        DB::transaction(function () use ($training, $employees): void {
            foreach ($employees as $employee) {
                $training->participants()->create(['employee_id' => $employee->id, 'attendance' => TrainingAttendance::Registered]);
            }
        });

        if ($employees->isNotEmpty()) {
            activity()->performedOn($training)->causedBy($actor)->withProperties(['peserta' => $employees->pluck('name')->all()])->log('Peserta pelatihan ditambah');
            $this->notifyParticipants($training, $employees, 'Anda terdaftar di pelatihan: '.$training->title);
        }

        return $employees->count();
    }

    public function removeParticipant(TrainingParticipant $participant, User $actor): void
    {
        $this->ensure(self::canManage($actor), 'Peserta pelatihan diatur oleh HRD.');
        $this->ensure($participant->training->status === TrainingStatus::Planned, 'Peserta pelatihan yang sudah selesai tidak bisa dihapus.');

        activity()->performedOn($participant->training)->causedBy($actor)->withProperties(['peserta' => $participant->employee->name])->log('Peserta pelatihan dihapus');
        $participant->delete();
    }

    /**
     * Catat kehadiran dan hasil semua peserta, lalu tandai pelatihan selesai.
     *
     * @param  array<int, array{attendance: string, passed?: bool|string|null, score?: int|string|null, notes?: ?string}>  $results  per id peserta
     */
    public function complete(Training $training, array $results, User $actor): void
    {
        $this->ensure(self::canManage($actor), 'Hasil pelatihan dicatat oleh HRD.');
        $this->ensure($training->status !== TrainingStatus::Cancelled, 'Pelatihan yang dibatalkan tidak bisa diselesaikan.');
        $this->ensure(! $training->starts_on->isAfter(today()), 'Pelatihan belum dimulai, hasilnya belum bisa dicatat.');
        $this->ensure($training->participants()->exists(), 'Tambahkan peserta dulu sebelum mencatat hasil.');

        DB::transaction(function () use ($training, $results, $actor): void {
            foreach ($training->participants as $participant) {
                $result = $results[$participant->id] ?? null;

                if ($result === null) {
                    continue;
                }

                $attendance = TrainingAttendance::from($result['attendance']);
                $attended = $attendance === TrainingAttendance::Attended;
                $score = ($result['score'] ?? null) === null || $result['score'] === '' ? null : (int) $result['score'];
                $this->ensure($score === null || ($score >= 0 && $score <= 100), 'Nilai pelatihan 0 sampai 100.');

                $participant->update([
                    'attendance' => $attendance,
                    'passed' => $attended && ($result['passed'] ?? null) !== null && $result['passed'] !== '' ? (bool) $result['passed'] : null,
                    'score' => $attended ? $score : null,
                    'notes' => $result['notes'] ?? null,
                ]);
            }

            $training->update(['status' => TrainingStatus::Completed, 'completed_at' => $training->completed_at ?? now()]);
            activity()->performedOn($training)->causedBy($actor)->log('Hasil pelatihan dicatat');
        });
    }

    public function cancel(Training $training, string $reason, User $actor): void
    {
        $this->ensure(self::canManage($actor), 'Pelatihan diatur oleh HRD.');
        $this->ensure($training->status === TrainingStatus::Planned, 'Hanya pelatihan yang masih direncanakan yang bisa dibatalkan.');
        $this->ensure(mb_strlen(trim($reason)) >= 3, 'Tulis alasan pembatalan.');

        $training->update(['status' => TrainingStatus::Cancelled, 'cancel_reason' => trim($reason)]);
        activity()->performedOn($training)->causedBy($actor)->withProperties(['alasan' => $reason])->log('Pelatihan dibatalkan');

        $this->notifyParticipants($training, $training->participants()->with('employee.user')->get()->pluck('employee'), 'Pelatihan dibatalkan: '.$training->title, 'Alasan: '.trim($reason), 'danger');
    }

    /**
     * Simpan sertifikat peserta sebagai dokumen karyawan (jenis Sertifikat), lengkap dengan tanggal habis berlaku.
     */
    public function attachCertificate(TrainingParticipant $participant, string $path, string $originalName, ?string $number, CarbonImmutable $issuedOn, ?CarbonImmutable $expiresOn, User $actor): EmployeeDocument
    {
        $this->ensure(self::canManage($actor), 'Sertifikat diunggah oleh HRD.');
        $this->ensure($participant->attendance === TrainingAttendance::Attended, 'Sertifikat hanya untuk peserta yang hadir.');
        $this->ensure($participant->passed !== false, 'Peserta yang tidak lulus tidak mendapat sertifikat.');
        $this->ensure($expiresOn === null || $expiresOn->isAfter($issuedOn), 'Tanggal habis berlaku harus sesudah tanggal terbit.');

        return DB::transaction(function () use ($participant, $path, $originalName, $number, $issuedOn, $expiresOn, $actor): EmployeeDocument {
            $old = $participant->certificate;

            $document = EmployeeDocument::query()->create([
                'employee_id' => $participant->employee_id,
                'type' => DocumentType::Certificate,
                'number' => $number,
                'issued_on' => $issuedOn,
                'expires_on' => $expiresOn,
                'disk' => 'local',
                'path' => $path,
                'original_name' => $originalName,
                'notes' => 'Sertifikat pelatihan: '.$participant->training->title,
                'uploaded_by_user_id' => $actor->id,
            ]);

            $participant->update(['employee_document_id' => $document->id]);
            $old?->delete();

            activity()->performedOn($participant->training)->causedBy($actor)->withProperties(['peserta' => $participant->employee->name])->log('Sertifikat pelatihan diunggah');

            return $document;
        });
    }

    public static function defaultExpiry(Training $training, CarbonImmutable $issuedOn): ?CarbonImmutable
    {
        return $training->certificate_valid_months === null ? null : $issuedOn->addMonthsNoOverflow($training->certificate_valid_months);
    }

    /**
     * Total jam pelatihan yang dihadiri karyawan dalam satu tahun.
     */
    public static function hoursInYear(Employee $employee, int $year): float
    {
        return (float) TrainingParticipant::query()
            ->join('trainings', 'trainings.id', '=', 'training_participants.training_id')
            ->where('training_participants.employee_id', $employee->id)
            ->where('training_participants.attendance', TrainingAttendance::Attended)
            ->where('trainings.status', TrainingStatus::Completed)
            ->whereYear('trainings.starts_on', $year)
            ->sum('trainings.hours');
    }

    /**
     * Ingatkan peserta pelatihan yang mulai sesuai Setting training.reminder_days. Dijalankan tiap pagi.
     */
    public function sendReminders(): int
    {
        $date = today()->addDays(max(0, (int) Setting::get('training.reminder_days')));
        $count = 0;

        Training::query()
            ->where('status', TrainingStatus::Planned)
            ->whereDate('starts_on', '<=', $date)
            ->whereDate('starts_on', '>=', today())
            ->whereNull('reminded_at')
            ->with('participants.employee.user')
            ->each(function (Training $training) use (&$count): void {
                $when = $training->starts_on->isToday() ? 'hari ini' : $training->starts_on->translatedFormat('l, j F Y');
                $this->notifyParticipants(
                    $training,
                    $training->participants->pluck('employee'),
                    'Pengingat pelatihan '.$when.': '.$training->title,
                    collect([$training->start_time ? 'Mulai '.$training->start_time : null, $training->location])->filter()->implode(' · ') ?: null,
                    'warning',
                );
                $training->update(['reminded_at' => now()]);
                $count++;
            });

        return $count;
    }

    /**
     * @param  Collection<int, Employee|null>  $employees
     */
    private function notifyParticipants(Training $training, Collection $employees, string $title, ?string $body = null, string $status = 'info'): void
    {
        $body ??= $training->dateLabel().($training->location ? ' · '.$training->location : '');

        foreach ($employees->filter() as $employee) {
            $employee->user?->notify(new ActivityNotice($title, $body, null, 'heroicon-o-academic-cap', $status));
        }
    }

    private function ensure(bool $condition, string $message): void
    {
        if (! $condition) {
            throw new BusinessRuleException($message);
        }
    }
}
