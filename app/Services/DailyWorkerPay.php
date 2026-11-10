<?php

namespace App\Services;

use App\Enums\AttendanceStatus;
use App\Enums\EmploymentType;
use App\Enums\PayFrequency;
use App\Enums\PayrollStatus;
use App\Enums\RequestKind;
use App\Enums\RequestStatus;
use App\Exceptions\BusinessRuleException;
use App\Models\Attendance;
use App\Models\Employee;
use App\Models\EmployeePayrollProfile;
use App\Models\EmployeeRequest;
use App\Models\OvertimeParticipant;
use App\Models\PayrollRun;
use App\Models\Setting;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * Aturan upah Harian Lepas (HL): dibayar per hari masuk, periode mingguan (bawaan Kamis–Rabu),
 * HRD melapor ke Finance di hari awal periode berikutnya dan Finance transfer di hari bayar (bawaan Sabtu).
 *
 * Hari yang dibayar (hanya hari kerja; masuk Sabtu/Minggu dihitung lembur lewat SPL): hadir, terlambat, dinas luar, sakit dengan surat dokter, dan cuti/izin yang diputuskan HRD tetap dibayar
 * (misalnya keluarga meninggal atau menikah). Alpa, libur, dan cuti/izin yang tidak dibayar tidak dihitung.
 */
class DailyWorkerPay
{
    /**
     * Jenis pengajuan yang dibayar atau tidaknya diputuskan HRD per kasus.
     *
     * @var list<RequestKind>
     */
    public const DECIDED_KINDS = [RequestKind::Leave, RequestKind::Permission];

    public const WEEKDAYS = [0 => 'Minggu', 1 => 'Senin', 2 => 'Selasa', 3 => 'Rabu', 4 => 'Kamis', 5 => 'Jumat', 6 => 'Sabtu'];

    public function __construct(private WorkCalendar $calendar) {}

    public function startWeekday(): int
    {
        return (int) Setting::get('daily_worker.period_start_weekday');
    }

    public function startWeekdayName(): string
    {
        return self::WEEKDAYS[$this->startWeekday()];
    }

    public function endWeekdayName(): string
    {
        return self::WEEKDAYS[($this->startWeekday() + 6) % 7];
    }

    public function payWeekdayName(): string
    {
        return self::WEEKDAYS[(int) Setting::get('daily_worker.pay_weekday')];
    }

    /**
     * Awal periode yang memuat tanggal ini.
     */
    public function periodStartFor(CarbonImmutable $date): CarbonImmutable
    {
        $date = $date->startOfDay();

        return $date->dayOfWeek === $this->startWeekday() ? $date : $date->previous($this->startWeekday());
    }

    /**
     * Periode terakhir yang sudah selesai: yang dilaporkan HRD ke Finance pagi ini (bila hari ini hari lapor) atau terakhir kali.
     */
    public function lastClosedPeriodStart(?CarbonImmutable $today = null): CarbonImmutable
    {
        return $this->periodStartFor($today ?? CarbonImmutable::today())->subWeek();
    }

    public function periodEnd(CarbonImmutable $start): CarbonImmutable
    {
        return $start->startOfDay()->addDays(6);
    }

    /**
     * Hari transfer: hari bayar pertama setelah periode berakhir (bawaan Sabtu setelah Rabu).
     */
    public function payDateFor(CarbonImmutable $periodEnd): CarbonImmutable
    {
        return $periodEnd->startOfDay()->next((int) Setting::get('daily_worker.pay_weekday'));
    }

    public function isReportDay(CarbonImmutable $date): bool
    {
        return $date->dayOfWeek === $this->startWeekday();
    }

    public function defaultWage(): int
    {
        return (int) Setting::get('daily_worker.default_wage');
    }

    /**
     * Upah per hari dari data gaji karyawan; bila belum diisi memakai tarif bawaan perusahaan.
     */
    public function wageFor(?EmployeePayrollProfile $profile): int
    {
        return $profile !== null && $profile->daily_wage > 0 ? $profile->daily_wage : $this->defaultWage();
    }

    /**
     * Rincian per tanggal satu karyawan HL dalam periode.
     *
     * @return array{days: list<array{date: CarbonImmutable, status: AttendanceStatus|null, paid: bool, label: string, pending: bool}>, paid_days: int, sick_paid_days: int, decided_paid_days: int, pending_days: int}
     */
    public function summarize(Employee $employee, CarbonImmutable $start, CarbonImmutable $end): array
    {
        $attendances = Attendance::query()
            ->where('employee_id', $employee->id)
            ->whereDate('work_date', '>=', $start)
            ->whereDate('work_date', '<=', $end)
            ->with(['employeeRequest' => fn ($query) => $query->with('leaveType')->withCount('attachments')])
            ->get()
            ->keyBy(fn (Attendance $attendance): string => $attendance->work_date->toDateString());

        $days = [];
        $totals = ['paid_days' => 0, 'sick_paid_days' => 0, 'decided_paid_days' => 0, 'pending_days' => 0];

        for ($date = $start->startOfDay(); $date->lessThanOrEqualTo($end); $date = $date->addDay()) {
            $attendance = $attendances->get($date->toDateString());
            $day = ['date' => $date, 'status' => $attendance?->status, ...$this->evaluate($attendance, $this->calendar->isWorkDay($employee, $date))];
            $days[] = $day;

            if ($day['paid']) {
                $totals['paid_days']++;
                $totals['sick_paid_days'] += $day['status'] === AttendanceStatus::Sick ? 1 : 0;
                $totals['decided_paid_days'] += in_array($day['status'], [AttendanceStatus::Leave, AttendanceStatus::Permission], true) ? 1 : 0;
            }

            $totals['pending_days'] += $day['pending'] ? 1 : 0;
        }

        return ['days' => $days, ...$totals];
    }

    /**
     * Rekap satu periode untuk semua karyawan HL: dipakai halaman Rekap Harian Lepas dan Excel laporan ke Finance.
     *
     * @return Collection<int, array{employee: Employee, wage: int, summary: array<string, mixed>, base_pay: int, overtime_pay: int, meal_allowance: int, total: int}>
     */
    public function week(CarbonImmutable $start): Collection
    {
        $end = $this->periodEnd($start);

        return $this->employees($start, $end)->map(function (Employee $employee) use ($start, $end): array {
            $summary = $this->summarize($employee, $start, $end);
            $wage = $this->wageFor($employee->payrollProfile);
            $overtime = OvertimeParticipant::totalsFor($employee->id, $start, $end, $employee->payrollProfile?->overtime_hourly_rate ?? 0);
            $overtimePay = $overtime['pay'];
            $basePay = $summary['paid_days'] * $wage;

            return [
                'employee' => $employee,
                'wage' => $wage,
                'summary' => $summary,
                'base_pay' => $basePay,
                'overtime_pay' => $overtimePay,
                'meal_allowance' => $overtime['meal_allowance'],
                'total' => $basePay + $overtimePay + $overtime['meal_allowance'],
            ];
        })->values();
    }

    /**
     * Karyawan HL yang aktif di periode ini (sudah masuk, belum keluar sebelum periode mulai).
     *
     * @return Collection<int, Employee>
     */
    public function employees(CarbonImmutable $start, CarbonImmutable $end): Collection
    {
        return Employee::query()
            ->with(['department', 'position', 'payrollProfile'])
            ->where('employment_type', EmploymentType::DailyWorker)
            ->where(fn ($query) => $query->whereNull('join_date')->orWhereDate('join_date', '<=', $end))
            ->where(fn ($query) => $query->whereNull('resign_date')->orWhereDate('resign_date', '>=', $start))
            ->where(fn ($query) => $query->where('is_active', true)->orWhereNotNull('resign_date'))
            ->orderBy('name')
            ->get()
            ->filter(fn (Employee $employee): bool => $employee->payrollProfile?->is_included ?? true)
            ->values();
    }

    /**
     * Cuti/izin karyawan HL di periode ini yang belum diputuskan HRD dibayar atau tidak.
     *
     * @return Collection<int, EmployeeRequest>
     */
    public function pendingDecisions(CarbonImmutable $start, CarbonImmutable $end): Collection
    {
        return EmployeeRequest::query()
            ->with(['employee', 'leaveType'])
            ->whereHas('employee', fn ($query) => $query->where('employment_type', EmploymentType::DailyWorker))
            ->whereIn('kind', self::DECIDED_KINDS)
            ->whereIn('status', [RequestStatus::Pending, RequestStatus::Approved])
            ->whereNull('daily_worker_paid')
            ->whereDate('start_date', '<=', $end)
            ->whereDate('end_date', '>=', $start)
            ->orderBy('start_date')
            ->get();
    }

    public function needsDecision(EmployeeRequest $request): bool
    {
        return $request->employee?->employment_type === EmploymentType::DailyWorker
            && in_array($request->kind, self::DECIDED_KINDS, true)
            && in_array($request->status, [RequestStatus::Pending, RequestStatus::Approved], true);
    }

    /**
     * HRD memutuskan hari cuti/izin karyawan HL tetap dibayar atau tidak (misalnya duka atau pernikahan keluarga).
     */
    public function decide(EmployeeRequest $request, bool $paid, ?string $note, User $actor): EmployeeRequest
    {
        if (! $actor->isHrd()) {
            throw new BusinessRuleException('Keputusan dibayar atau tidak untuk Harian Lepas hanya oleh HRD.');
        }

        if (! $this->needsDecision($request)) {
            throw new BusinessRuleException('Keputusan bayar hanya untuk cuti/izin karyawan Harian Lepas yang masih berlaku.');
        }

        $reported = PayrollRun::query()
            ->where('frequency', PayFrequency::Weekly)
            ->whereIn('status', [PayrollStatus::Final, PayrollStatus::Paid])
            ->whereDate('period_start', '<=', $request->end_date)
            ->whereDate('period_end', '>=', $request->start_date)
            ->first();

        if ($reported !== null) {
            throw new BusinessRuleException("Upah minggu itu ({$reported->code}) sudah dilaporkan ke Finance. Buka kembali penggajiannya dulu bila perlu diubah.");
        }

        $request->update([
            'daily_worker_paid' => $paid,
            'daily_worker_pay_note' => filled($note) ? trim($note) : null,
            'daily_worker_pay_decided_by_user_id' => $actor->id,
            'daily_worker_pay_decided_at' => now(),
        ]);

        return $request;
    }

    /**
     * Sheet Excel untuk dilaporkan HRD ke Finance dan dilihat manajemen.
     *
     * @return list<list<string|int|float|null>>
     */
    public function excelRows(CarbonImmutable $start): array
    {
        $end = $this->periodEnd($start);
        $dates = collect(range(0, 6))->map(fn (int $offset): CarbonImmutable => $start->addDays($offset));
        $rows = [
            ['Rekap Upah Harian Lepas '.$start->translatedFormat('j M').' – '.$end->translatedFormat('j M Y').' · transfer '.$this->payDateFor($end)->translatedFormat('l, j F Y')],
            [],
            ['NIK', 'Nama', 'Departemen', ...$dates->map(fn (CarbonImmutable $date): string => mb_substr(self::WEEKDAYS[$date->dayOfWeek], 0, 3).' '.$date->format('d/m'))->all(),
                'Hari dibayar', 'Upah/hari', 'Upah', 'Lembur', 'Uang makan', 'Total', 'Rekening BCA', 'Atas nama', 'Keterangan'],
        ];

        foreach ($this->week($start) as $row) {
            $employee = $row['employee'];
            $rows[] = [
                $employee->nik, $employee->name, $employee->department?->name,
                ...array_map(fn (array $day): string => $day['label'].($day['paid'] ? ' ✓' : ''), $row['summary']['days']),
                $row['summary']['paid_days'], $row['wage'], $row['base_pay'], $row['overtime_pay'], $row['meal_allowance'], $row['total'],
                (string) $employee->payrollProfile?->bank_account_number, $employee->payrollProfile?->bank_account_name,
                trim($this->note($row['summary']).(blank($employee->payrollProfile?->bank_account_number) ? ' Rekening belum diisi.' : '')),
            ];
        }

        return $rows;
    }

    /**
     * Keterangan hari yang dibayar di luar hadir biasa, untuk slip dan laporan.
     *
     * @param  array{sick_paid_days: int, decided_paid_days: int, pending_days: int}  $summary
     */
    public function note(array $summary): string
    {
        return collect([
            $summary['sick_paid_days'] > 0 ? "Sakit dengan surat dokter {$summary['sick_paid_days']} hari dibayar." : null,
            $summary['decided_paid_days'] > 0 ? "Cuti/izin dibayar keputusan HRD {$summary['decided_paid_days']} hari." : null,
            $summary['pending_days'] > 0 ? "{$summary['pending_days']} hari cuti/izin menunggu keputusan HRD." : null,
        ])->filter()->implode(' ');
    }

    /**
     * @return array{paid: bool, label: string, pending: bool}
     */
    private function evaluate(?Attendance $attendance, bool $isWorkDay): array
    {
        $request = $attendance?->employeeRequest;

        if (! $isWorkDay) {
            $worked = in_array($attendance?->status, [AttendanceStatus::Present, AttendanceStatus::Late, AttendanceStatus::FieldDuty], true);

            return ['paid' => false, 'label' => $worked ? 'Masuk (lembur)' : 'Libur', 'pending' => false];
        }

        return match ($attendance?->status) {
            null => ['paid' => false, 'label' => '-', 'pending' => false],
            AttendanceStatus::Present, AttendanceStatus::Late, AttendanceStatus::FieldDuty => ['paid' => true, 'label' => $attendance->status->getLabel(), 'pending' => false],
            AttendanceStatus::Sick => (bool) Setting::get('daily_worker.pay_sick_with_letter') && ($request?->attachments_count ?? 0) > 0
                ? ['paid' => true, 'label' => 'Sakit (SKD)', 'pending' => false]
                : ['paid' => false, 'label' => 'Sakit tanpa SKD', 'pending' => false],
            AttendanceStatus::Leave, AttendanceStatus::Permission => match ($request?->daily_worker_paid) {
                true => ['paid' => true, 'label' => ($request->leaveType?->name ?? $attendance->status->getLabel()).' (dibayar)', 'pending' => false],
                false => ['paid' => false, 'label' => ($request->leaveType?->name ?? $attendance->status->getLabel()).' (tidak dibayar)', 'pending' => false],
                null => ['paid' => false, 'label' => ($request?->leaveType?->name ?? $attendance->status->getLabel()).($request !== null ? ' (menunggu HRD)' : ''), 'pending' => $request !== null],
            },
            default => ['paid' => false, 'label' => $attendance->status->getLabel(), 'pending' => false],
        };
    }
}
