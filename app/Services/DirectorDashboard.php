<?php

namespace App\Services;

use App\Enums\AttendanceStatus;
use App\Enums\CandidateStage;
use App\Enums\ContractStatus;
use App\Enums\ExitStatus;
use App\Enums\PayFrequency;
use App\Models\Attendance;
use App\Models\Candidate;
use App\Models\Employee;
use App\Models\EmployeeExit;
use App\Models\EmploymentContract;
use App\Models\PayrollLine;
use App\Models\PayrollRun;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * Angka ringkas untuk Direksi dalam satu halaman: jumlah karyawan, kehadiran, keterlambatan, biaya lembur, biaya gaji,
 * kontrak yang akan habis, rekrutmen, dan karyawan keluar. Semua dihitung dari data yang sudah ada di aplikasi.
 */
class DirectorDashboard
{
    private const PRESENT = [AttendanceStatus::Present, AttendanceStatus::Late, AttendanceStatus::FieldDuty];

    public function __construct(private OvertimeCostReport $overtime) {}

    /**
     * @return array<string, mixed>
     */
    public function summary(CarbonImmutable $month): array
    {
        $start = $month->startOfMonth();
        $end = $month->endOfMonth();

        return [
            'headcount' => $this->headcount($start, $end),
            'today' => $this->today(),
            'attendance' => $this->attendance($start, $end),
            'overtime' => $this->overtimeCost($start, $end),
            'payroll' => $this->payroll($start, $end),
            'payroll_trend' => $this->payrollTrend($end),
            'contracts' => $this->contracts(),
            'pipeline' => $this->pipeline($start, $end),
        ];
    }

    /**
     * @return array{active: int, joined: int, left: int, by_type: array<string, int>}
     */
    private function headcount(CarbonImmutable $start, CarbonImmutable $end): array
    {
        $active = Employee::query()->where('is_active', true);

        return [
            'active' => $active->clone()->count(),
            'joined' => Employee::query()->whereBetween('join_date', [$start->toDateString(), $end->toDateString()])->count(),
            'left' => Employee::query()->whereBetween('resign_date', [$start->toDateString(), $end->toDateString()])->count(),
            'by_type' => $active->clone()->get(['employment_type'])->countBy(fn (Employee $employee): string => $employee->employment_type?->getLabel() ?? '-')->all(),
        ];
    }

    /**
     * @return array{present: int, late: int, away: int, absent: int, not_yet: int}
     */
    private function today(): array
    {
        $counts = Attendance::query()->whereDate('work_date', today())->selectRaw('status, count(*) as total')->groupBy('status')->pluck('total', 'status');
        $count = fn (AttendanceStatus ...$statuses): int => collect($statuses)->sum(fn (AttendanceStatus $status): int => (int) ($counts[$status->value] ?? 0));
        $recorded = (int) $counts->sum();

        return [
            'present' => $count(...self::PRESENT),
            'late' => $count(AttendanceStatus::Late),
            'away' => $count(AttendanceStatus::Leave, AttendanceStatus::Permission, AttendanceStatus::Sick),
            'absent' => $count(AttendanceStatus::Absent),
            'not_yet' => max(0, Employee::query()->where('is_active', true)->count() - $recorded),
        ];
    }

    /**
     * Kehadiran sebulan per departemen: hari hadir, terlambat, alpa, dan persentase tepat waktu.
     *
     * @return array{present: int, late: int, late_minutes: int, absent: int, on_time_rate: float|null, departments: list<array{name: string, present: int, late: int, absent: int, late_minutes: int, on_time_rate: float|null}>}
     */
    private function attendance(CarbonImmutable $start, CarbonImmutable $end): array
    {
        $rows = Attendance::query()
            ->join('employees', 'employees.id', '=', 'attendances.employee_id')
            ->leftJoin('departments', 'departments.id', '=', 'employees.department_id')
            ->whereBetween('attendances.work_date', [$start->toDateString(), $end->toDateString()])
            ->selectRaw('coalesce(departments.name, ?) as department, attendances.status as status_code, count(*) as total, sum(coalesce(attendances.late_minutes, 0)) as minutes', ['Tanpa departemen'])
            ->groupBy('department', 'attendances.status')
            ->toBase()
            ->get();

        $summarize = function (Collection $rows): array {
            $sum = fn (AttendanceStatus ...$statuses): int => (int) $rows->whereIn('status_code', array_map(fn (AttendanceStatus $status): string => $status->value, $statuses))->sum('total');
            $present = $sum(...self::PRESENT);
            $late = $sum(AttendanceStatus::Late);

            return [
                'present' => $present,
                'late' => $late,
                'absent' => $sum(AttendanceStatus::Absent),
                'late_minutes' => (int) $rows->where('status_code', AttendanceStatus::Late->value)->sum('minutes'),
                'on_time_rate' => $present > 0 ? round(($present - $late) / $present * 100, 1) : null,
            ];
        };

        $departments = $rows->groupBy('department')
            ->map(fn (Collection $group, string $name): array => ['name' => $name, ...$summarize($group)])
            ->sortBy('on_time_rate')
            ->values()
            ->all();

        return [...$summarize($rows), 'departments' => $departments];
    }

    /**
     * @return array{hours: float, total: int, count: int, top: list<array{name: string, department: ?string, hours: float, total: int}>}
     */
    private function overtimeCost(CarbonImmutable $start, CarbonImmutable $end): array
    {
        $participants = $this->overtime->participants($start, $end);
        $totals = $this->overtime->totals($participants);
        $top = collect($this->overtime->perEmployee($participants))->sortByDesc('total')->take(5)
            ->map(fn (array $row): array => ['name' => $row['name'], 'department' => $row['department'], 'hours' => $row['hours'], 'total' => $row['total']])
            ->values()->all();

        return ['hours' => round($totals['hours'], 1), 'total' => $totals['total'], 'count' => $totals['count'], 'top' => $top];
    }

    /**
     * Biaya gaji periode yang tanggal bayarnya jatuh di bulan ini: bulanan dan Harian Lepas mingguan, termasuk BPJS bagian perusahaan.
     *
     * @return array{monthly_gross: int, monthly_net: int, weekly_gross: int, company_bpjs: int, total_cost: int, employees: int, runs: list<array{code: string, label: string, status: string, gross: int}>}
     */
    private function payroll(CarbonImmutable $start, CarbonImmutable $end): array
    {
        $runs = PayrollRun::query()
            ->whereBetween('period_end', [$start->toDateString(), $end->toDateString()])
            ->orderBy('period_start')
            ->get();
        $lines = PayrollLine::query()->whereIn('payroll_run_id', $runs->pluck('id'))->get();
        $byRun = $lines->groupBy('payroll_run_id');
        $sumFor = fn (PayFrequency $frequency, string $column): int => (int) $runs->where('frequency', $frequency)
            ->sum(fn (PayrollRun $run): int => (int) ($byRun[$run->id] ?? collect())->sum($column));
        $companyBpjs = (int) $lines->sum(fn (PayrollLine $line): int => (int) $line->bpjs_health_company + (int) $line->bpjs_jht_company + (int) $line->bpjs_jp_company + (int) $line->bpjs_jkk_company + (int) $line->bpjs_jkm_company);
        $gross = (int) $lines->sum('gross_pay');

        return [
            'monthly_gross' => $sumFor(PayFrequency::Monthly, 'gross_pay'),
            'monthly_net' => $sumFor(PayFrequency::Monthly, 'net_pay'),
            'weekly_gross' => $sumFor(PayFrequency::Weekly, 'gross_pay'),
            'company_bpjs' => $companyBpjs,
            'total_cost' => $gross + $companyBpjs,
            'employees' => $lines->pluck('employee_id')->unique()->count(),
            'runs' => $runs->map(fn (PayrollRun $run): array => [
                'code' => $run->code,
                'label' => $run->periodLabel(),
                'status' => $run->status->getLabel(),
                'gross' => (int) ($byRun[$run->id] ?? collect())->sum('gross_pay'),
            ])->values()->all(),
        ];
    }

    /**
     * Total gaji kotor 6 bulan terakhir (bulanan + HL), untuk melihat naik-turunnya biaya.
     *
     * @return list<array{month: string, gross: int}>
     */
    private function payrollTrend(CarbonImmutable $end): array
    {
        return collect(range(5, 0))->map(function (int $back) use ($end): array {
            $month = $end->startOfMonth()->subMonthsNoOverflow($back);
            $gross = (int) PayrollLine::query()
                ->whereHas('payrollRun', fn ($query) => $query->whereBetween('period_end', [$month->toDateString(), $month->endOfMonth()->toDateString()]))
                ->sum('gross_pay');

            return ['month' => $month->translatedFormat('M Y'), 'gross' => $gross];
        })->all();
    }

    /**
     * @return array{expiring: Collection<int, Employee>, awaiting_signature: int, awaiting_employee: int}
     */
    private function contracts(): array
    {
        return [
            'expiring' => Employee::query()->with(['department', 'position'])->where('is_active', true)
                ->whereBetween('contract_end_date', [today()->toDateString(), today()->addDays(30)->toDateString()])
                ->orderBy('contract_end_date')->get(),
            'awaiting_signature' => EmploymentContract::query()->where('status', ContractStatus::AwaitingCompany)->count(),
            'awaiting_employee' => EmploymentContract::query()->where('status', ContractStatus::AwaitingEmployee)->count(),
        ];
    }

    /**
     * @return array{applications: int, in_process: int, hired: int, exits_open: int}
     */
    private function pipeline(CarbonImmutable $start, CarbonImmutable $end): array
    {
        return [
            'applications' => Candidate::query()->whereBetween('applied_on', [$start->toDateString(), $end->toDateString()])->count(),
            'in_process' => Candidate::query()->whereNotIn('stage', [CandidateStage::Hired, CandidateStage::Rejected])->count(),
            'hired' => Candidate::query()->where('stage', CandidateStage::Hired)->whereBetween('updated_at', [$start, $end->endOfDay()])->count(),
            'exits_open' => EmployeeExit::query()->whereIn('status', [ExitStatus::Submitted, ExitStatus::Processing])->count(),
        ];
    }
}
