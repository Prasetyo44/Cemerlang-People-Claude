<?php

namespace App\Services;

use App\Enums\IncidentSeverity;
use App\Enums\IncidentStatus;
use App\Enums\PositionLevel;
use App\Exceptions\BusinessRuleException;
use App\Filament\Resources\PpeIssuances\PpeIssuanceResource;
use App\Filament\Resources\SafetyIncidents\SafetyIncidentResource;
use App\Models\Employee;
use App\Models\PpeIssuance;
use App\Models\SafetyIncident;
use App\Models\Setting;
use App\Models\User;
use App\Notifications\ActivityNotice;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;

/**
 * K3 (keselamatan dan kesehatan kerja): siapa saja bisa melaporkan kecelakaan atau kejadian hampir celaka,
 * petugas K3 (HRD dan departemen yang dipilih di Pengaturan Umum) menindaklanjuti dan mencatat pembagian APD.
 */
class SafetyService
{
    public const MAX_PHOTOS = 5;

    public function __construct(private AttachmentStorage $attachments) {}

    /**
     * Petugas K3: HRD/Tim IT dan karyawan di departemen yang dipilih (misalnya HSE).
     */
    public static function isOfficer(?User $user): bool
    {
        if ($user === null) {
            return false;
        }

        $departmentId = $user->employee?->department_id;

        return $user->isHrd() || ($departmentId !== null && in_array($departmentId, array_map('intval', (array) Setting::get('safety.officer_department_ids')), true));
    }

    public static function seesAll(?User $user): bool
    {
        return self::isOfficer($user) || ($user?->hasRole(User::ROLE_DIRECTOR) ?? false);
    }

    /**
     * Petugas & Direksi melihat semua laporan. Kepala ke atas melihat laporan departemennya dan timnya. Lainnya hanya laporannya sendiri atau yang menimpa dirinya.
     *
     * @param  Builder<SafetyIncident>  $query
     * @return Builder<SafetyIncident>
     */
    public static function scopeVisibleTo(Builder $query, User $user): Builder
    {
        if (self::seesAll($user)) {
            return $query;
        }

        $employee = $user->employee;
        $isHead = ($employee?->positionLevel()->value ?? 0) >= PositionLevel::Kepala->value;

        return $query->where(function (Builder $visible) use ($user, $employee, $isHead): void {
            $visible->where('reported_by_user_id', $user->id)
                ->orWhereIn('employee_id', $user->visibleEmployeeIds());

            if ($isHead && $employee?->department_id !== null) {
                $visible->orWhere('department_id', $employee->department_id);
            }
        });
    }

    /**
     * @param  array{occurred_at: string, location: string, severity: IncidentSeverity|string, description: string, employee_id?: int|string|null, department_id?: int|string|null, immediate_action?: ?string}  $data
     * @param  list<UploadedFile>  $photos
     */
    public function report(array $data, array $photos, User $actor): SafetyIncident
    {
        $occurredAt = CarbonImmutable::parse($data['occurred_at']);
        $this->ensure(! $occurredAt->isAfter(now()->addMinutes(5)), 'Waktu kejadian tidak boleh di masa depan.');
        $this->ensure($occurredAt->isAfter(now()->subDays(90)), 'Kejadian lebih dari 90 hari lalu dilaporkan langsung ke petugas K3.');
        $this->ensure(mb_strlen(trim($data['description'])) >= 10, 'Ceritakan kejadiannya minimal 10 huruf.');
        $this->ensure(count($photos) <= self::MAX_PHOTOS, 'Maksimal '.self::MAX_PHOTOS.' foto.');

        $severity = self::severity($data['severity']);
        $victim = filled($data['employee_id'] ?? null) ? Employee::query()->find($data['employee_id']) : null;
        $this->ensure($severity === IncidentSeverity::NearMiss || $victim !== null, 'Pilih karyawan yang menjadi korban. Bila tidak ada korban, pilih "Hampir celaka".');
        $departmentId = $victim?->department_id ?? (filled($data['department_id'] ?? null) ? (int) $data['department_id'] : $actor->employee?->department_id);

        $incident = DB::transaction(function () use ($data, $photos, $actor, $occurredAt, $severity, $victim, $departmentId): SafetyIncident {
            $incident = SafetyIncident::query()->create([
                'code' => DocumentNumbering::next('laporan_k3', SafetyIncident::query()),
                'occurred_at' => $occurredAt,
                'location' => trim($data['location']),
                'department_id' => $departmentId,
                'employee_id' => $victim?->id,
                'severity' => $severity,
                'description' => trim($data['description']),
                'immediate_action' => filled($data['immediate_action'] ?? null) ? trim($data['immediate_action']) : null,
                'status' => IncidentStatus::Reported,
                'reported_by_user_id' => $actor->id,
            ]);

            foreach ($photos as $photo) {
                $this->attachments->store($incident, $photo, $actor);
            }

            activity()->performedOn($incident)->causedBy($actor)->log('Laporan K3 dibuat');

            return $incident;
        });

        $recipients = $this->officers()
            ->merge($severity->stopsWork() ? User::role(User::ROLE_DIRECTOR)->where('is_active', true)->get() : [])
            ->push($victim?->supervisor?->user)
            ->filter()
            ->unique('id')
            ->reject(fn (User $user): bool => $user->is($actor));

        DB::afterCommit(fn () => Notification::send($recipients, new ActivityNotice(
            'Laporan K3 '.$incident->code.': '.$severity->shortLabel(),
            $incident->location.' · '.str($incident->description)->limit(80),
            SafetyIncidentResource::getUrl('view', ['record' => $incident]),
            'heroicon-o-exclamation-triangle',
            $severity->stopsWork() ? 'danger' : 'warning',
        )));

        return $incident;
    }

    /**
     * @param  array{severity?: IncidentSeverity|string|null, root_cause?: ?string, corrective_action?: ?string, lost_days?: int|string|null}  $data
     */
    public function followUp(SafetyIncident $incident, array $data, User $actor): void
    {
        $this->ensure(self::isOfficer($actor), 'Tindak lanjut K3 dicatat oleh petugas K3 atau HRD.');
        $this->ensure($incident->status !== IncidentStatus::Closed, 'Laporan sudah selesai.');
        $lostDays = (int) ($data['lost_days'] ?? $incident->lost_days);
        $this->ensure($lostDays >= 0 && $lostDays <= 365, 'Hari kerja hilang 0 sampai 365.');

        $incident->update([
            'severity' => filled($data['severity'] ?? null) ? self::severity($data['severity']) : $incident->severity,
            'root_cause' => $data['root_cause'] ?? $incident->root_cause,
            'corrective_action' => $data['corrective_action'] ?? $incident->corrective_action,
            'lost_days' => $lostDays,
            'status' => IncidentStatus::InProgress,
            'handled_by_user_id' => $actor->id,
        ]);
        activity()->performedOn($incident)->causedBy($actor)->log('Laporan K3 ditindaklanjuti');
    }

    public function close(SafetyIncident $incident, User $actor): void
    {
        $this->ensure(self::isOfficer($actor), 'Laporan K3 ditutup oleh petugas K3 atau HRD.');
        $this->ensure($incident->status !== IncidentStatus::Closed, 'Laporan sudah selesai.');
        $this->ensure(mb_strlen(trim((string) $incident->root_cause)) >= 5 && mb_strlen(trim((string) $incident->corrective_action)) >= 5, 'Isi penyebab dan tindakan perbaikan dulu (lewat "Tindak lanjut") supaya kejadian serupa tidak terulang.');

        $incident->update(['status' => IncidentStatus::Closed, 'closed_at' => now(), 'handled_by_user_id' => $actor->id]);
        activity()->performedOn($incident)->causedBy($actor)->log('Laporan K3 selesai');

        $reporter = $incident->reporter;

        if ($reporter !== null && ! $reporter->is($actor)) {
            $reporter->notify(new ActivityNotice(
                'Laporan K3 '.$incident->code.' selesai ditindaklanjuti',
                'Perbaikan: '.str((string) $incident->corrective_action)->limit(100),
                null,
                'heroicon-o-shield-check',
                'success',
            ));
        }
    }

    /**
     * Ringkasan untuk kepala halaman: hari tanpa kecelakaan kerja, jumlah kejadian tahun ini, hari kerja hilang.
     *
     * @return array{days_without_lost_time: ?int, last_lost_time: ?CarbonImmutable, this_year: int, near_miss: int, lost_days: int, open: int}
     */
    public static function stats(?CarbonImmutable $today = null): array
    {
        $today ??= CarbonImmutable::today();
        $stopsWork = array_map(fn (IncidentSeverity $severity): string => $severity->value, array_filter(IncidentSeverity::cases(), fn (IncidentSeverity $severity): bool => $severity->stopsWork()));
        $last = SafetyIncident::query()->whereIn('severity', $stopsWork)->max('occurred_at');
        $lastAt = $last === null ? null : CarbonImmutable::parse($last);
        $year = SafetyIncident::query()->whereYear('occurred_at', $today->year);

        return [
            'days_without_lost_time' => $lastAt === null ? null : (int) $lastAt->startOfDay()->diffInDays($today),
            'last_lost_time' => $lastAt,
            'this_year' => (clone $year)->where('severity', '!=', IncidentSeverity::NearMiss)->count(),
            'near_miss' => (clone $year)->where('severity', IncidentSeverity::NearMiss)->count(),
            'lost_days' => (int) (clone $year)->sum('lost_days'),
            'open' => SafetyIncident::query()->where('status', '!=', IncidentStatus::Closed)->count(),
        ];
    }

    /**
     * Jenis APD => berapa bulan sekali diganti.
     *
     * @return array<string, int>
     */
    public static function ppeItems(): array
    {
        return array_map('intval', (array) Setting::get('safety.ppe_items'));
    }

    /**
     * Catat APD yang diberikan ke satu atau beberapa karyawan. APD jenis yang sama yang masih dipakai ditandai sudah diganti.
     *
     * @param  list<int>  $employeeIds
     */
    public function issuePpe(array $employeeIds, string $item, ?string $size, int $quantity, CarbonImmutable $issuedOn, ?int $replaceMonths, ?string $notes, User $actor): int
    {
        $this->ensure(self::isOfficer($actor), 'APD dicatat oleh petugas K3 atau HRD.');
        $this->ensure(trim($item) !== '', 'Pilih jenis APD.');
        $this->ensure($quantity >= 1 && $quantity <= 100, 'Jumlah APD 1 sampai 100.');
        $this->ensure(! $issuedOn->isAfter(today()), 'Tanggal diberikan tidak boleh di masa depan.');
        $months = $replaceMonths ?? (self::ppeItems()[$item] ?? 0);
        $employees = Employee::query()->where('is_active', true)->whereKey($employeeIds)->get();
        $this->ensure($employees->isNotEmpty(), 'Pilih karyawan penerima APD.');

        DB::transaction(function () use ($employees, $item, $size, $quantity, $issuedOn, $months, $notes, $actor): void {
            foreach ($employees as $employee) {
                PpeIssuance::query()->where('employee_id', $employee->id)->where('item', $item)->whereNull('replaced_at')->update(['replaced_at' => now()]);
                PpeIssuance::query()->create([
                    'employee_id' => $employee->id,
                    'item' => trim($item),
                    'size' => filled($size) ? trim($size) : null,
                    'quantity' => $quantity,
                    'issued_on' => $issuedOn,
                    'replace_on' => $months > 0 ? $issuedOn->addMonthsNoOverflow($months) : null,
                    'notes' => $notes,
                    'issued_by_user_id' => $actor->id,
                ]);
            }
        });

        activity()->causedBy($actor)->withProperties(['apd' => $item, 'karyawan' => $employees->pluck('name')->all()])->log('APD diberikan');

        return $employees->count();
    }

    /**
     * Pengingat pagi untuk petugas K3: APD yang jatuh tempo ganti dalam beberapa hari (Setting safety.ppe_reminder_days).
     */
    public function sendPpeReminders(): int
    {
        $until = today()->addDays(max(0, (int) Setting::get('safety.ppe_reminder_days')));
        $due = PpeIssuance::query()
            ->whereNull('replaced_at')
            ->whereNotNull('replace_on')
            ->whereDate('replace_on', '<=', $until)
            ->whereHas('employee', fn (Builder $query) => $query->where('is_active', true))
            ->count();

        if ($due === 0) {
            return 0;
        }

        Notification::send($this->officers(), new ActivityNotice(
            $due.' APD karyawan perlu diganti',
            'Jatuh tempo sampai '.$until->translatedFormat('j F Y').'. Buka APD Karyawan, filter "Perlu diganti".',
            PpeIssuanceResource::getUrl('index'),
            'heroicon-o-shield-check',
            'warning',
        ));

        return $due;
    }

    /**
     * @return Collection<int, User>
     */
    private function officers(): Collection
    {
        $departments = array_map('intval', (array) Setting::get('safety.officer_department_ids'));

        return User::query()->where('is_active', true)
            ->where(fn (Builder $query) => $query->role([User::ROLE_HRD])
                ->orWhereHas('employee', fn (Builder $employee) => $employee->whereIn('department_id', $departments)->where('is_active', true)))
            ->get();
    }

    private static function severity(IncidentSeverity|string $value): IncidentSeverity
    {
        return $value instanceof IncidentSeverity ? $value : IncidentSeverity::from($value);
    }

    private function ensure(bool $condition, string $message): void
    {
        if (! $condition) {
            throw new BusinessRuleException($message);
        }
    }
}
