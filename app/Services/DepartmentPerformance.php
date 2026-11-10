<?php

namespace App\Services;

use App\Enums\AttendanceStatus;
use App\Enums\KpiDirection;
use App\Enums\KpiSource;
use App\Enums\PositionLevel;
use App\Enums\VisitOutcome;
use App\Exceptions\BusinessRuleException;
use App\Models\Department;
use App\Models\DepartmentKpi;
use App\Models\DepartmentKpiValue;
use App\Models\Setting;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Laporan kinerja per departemen: target bulanan per KPI, realisasi (diisi Kepala atau dihitung otomatis dari absensi,
 * lembur, kunjungan, laporan teknisi), persen pencapaian, dan nilai departemen untuk dipantau manajemen.
 *
 * Hak akses: Direksi, General Manager ke atas, dan Tim IT melihat semua departemen. Kepala/Manager melihat dan mengisi
 * realisasi departemennya sendiri beserta bagian di bawahnya. Target hanya diatur Direksi atau Tim IT.
 */
class DepartmentPerformance
{
    public const STATUS_ACHIEVED = 'tercapai';

    public const STATUS_NEAR = 'hampir';

    public const STATUS_BELOW = 'kurang';

    public const STATUS_EMPTY = 'belum_ada';

    /**
     * Pencapaian satu KPI dibatasi sekian persen saat menghitung nilai departemen, supaya satu KPI yang melampaui jauh
     * tidak menutupi KPI lain yang kurang.
     */
    private const SCORE_CAP = 120;

    /** @var array<string, array<int, array<string, float>>> fakta otomatis per bulan, per departemen */
    private array $factsCache = [];

    /** @var array<string, Collection<int, DepartmentKpiValue>> nilai KPI per bulan, per id KPI */
    private array $valuesCache = [];

    /** @var Collection<int, Collection<int, DepartmentKpi>>|null */
    private ?Collection $kpiCache = null;

    /** @var Collection<int, Department>|null */
    private ?Collection $treeCache = null;

    /** @var array<int, string> */
    private array $userNames = [];

    public static function seesAllDepartments(User $user): bool
    {
        return $user->isSystemOwner()
            || $user->hasRole(User::ROLE_DIRECTOR)
            || ($user->employee?->positionLevel()->value ?? -1) >= PositionLevel::GeneralManager->value;
    }

    public static function canManageTargets(User $user): bool
    {
        return $user->isSystemOwner() || $user->hasRole(User::ROLE_DIRECTOR);
    }

    /**
     * Departemen yang boleh dilihat pengguna.
     *
     * @return Collection<int, Department>
     */
    public function departmentsFor(User $user): Collection
    {
        $departments = Department::query()->where('is_active', true)->orderBy('name')->get();

        if (self::seesAllDepartments($user)) {
            return $departments->values();
        }

        $employee = $user->employee;

        if ($employee === null || $employee->department_id === null || $employee->positionLevel()->value < PositionLevel::Kepala->value) {
            return collect();
        }

        $allowed = $this->withDescendants($employee->department_id, $departments);

        return $departments->filter(fn (Department $department): bool => in_array($department->id, $allowed, true))->values();
    }

    public function canView(User $user, Department $department): bool
    {
        return $this->departmentsFor($user)->contains('id', $department->id);
    }

    /**
     * Kepala departemen (dan Direksi/IT) mengisi realisasi; Direksi/IT juga mengatur target.
     */
    public function canFillActuals(User $user, Department $department): bool
    {
        if (self::canManageTargets($user)) {
            return true;
        }

        $employee = $user->employee;

        if ($employee === null || $employee->department_id === null || $employee->positionLevel()->value < PositionLevel::Kepala->value) {
            return false;
        }

        return in_array($department->id, $this->withDescendants($employee->department_id, $this->tree()), true);
    }

    /**
     * Baris laporan satu departemen untuk satu bulan.
     *
     * @return array{
     *     score: float|null, status: string, filled: int, total: int,
     *     rows: list<array{kpi: DepartmentKpi, target: float|null, actual: float|null, note: string|null, achievement: float|null, status: string, automatic: bool, filled_by: string|null}>
     * }
     */
    public function report(Department $department, CarbonImmutable $month): array
    {
        $period = $month->startOfMonth();
        $kpis = $this->kpisOf($department);
        $values = $this->valuesFor($period);
        $this->rememberUserNames($kpis->map(fn (DepartmentKpi $kpi): ?int => $values->get($kpi->id)?->actual_filled_by_user_id)->filter()->unique()->all());
        $filledBy = $this->userNames;

        $rows = $kpis->map(function (DepartmentKpi $kpi) use ($values, $period, $filledBy): array {
            /** @var DepartmentKpiValue|null $value */
            $value = $values->get($kpi->id);
            $target = $value?->target;
            $automatic = $kpi->source->isAutomatic();
            $actual = $automatic ? $this->automaticActual($kpi, $period) : $value?->actual;
            $achievement = self::achievement($kpi->direction, $target, $actual);

            return [
                'kpi' => $kpi,
                'target' => $target,
                'actual' => $actual,
                'note' => $value?->note,
                'achievement' => $achievement,
                'status' => self::statusFor($achievement),
                'automatic' => $automatic,
                'filled_by' => $automatic ? null : ($value?->actual_filled_by_user_id ? ($filledBy[$value->actual_filled_by_user_id] ?? null) : null),
            ];
        })->values()->all();

        $score = $this->score($rows);

        return [
            'score' => $score,
            'status' => self::statusFor($score),
            'filled' => collect($rows)->filter(fn (array $row): bool => $row['achievement'] !== null)->count(),
            'total' => count($rows),
            'rows' => $rows,
        ];
    }

    /**
     * Ringkasan semua departemen yang boleh dilihat: nilai bulan ini dan tren beberapa bulan terakhir.
     *
     * @param  Collection<int, Department>  $departments
     * @return list<array{department: Department, score: float|null, status: string, filled: int, total: int, below: int, trend: list<array{month: string, score: float|null}>}>
     */
    public function overview(Collection $departments, CarbonImmutable $month, int $months = 6): array
    {
        return $departments->map(function (Department $department) use ($month, $months): array {
            $current = $this->report($department, $month);

            return [
                'department' => $department,
                'score' => $current['score'],
                'status' => $current['status'],
                'filled' => $current['filled'],
                'total' => $current['total'],
                'below' => collect($current['rows'])->where('status', self::STATUS_BELOW)->count(),
                'trend' => $this->trend($department, $month, $months),
            ];
        })->values()->all();
    }

    /**
     * Nilai departemen per bulan, dari bulan terlama ke bulan yang dipilih.
     *
     * @return list<array{month: string, score: float|null}>
     */
    public function trend(Department $department, CarbonImmutable $month, int $months = 6): array
    {
        return collect(range($months - 1, 0))
            ->map(function (int $back) use ($department, $month): array {
                $period = $month->startOfMonth()->subMonthsNoOverflow($back);

                return ['month' => $period->translatedFormat('M y'), 'score' => $this->report($department, $period)['score']];
            })
            ->all();
    }

    /**
     * Nilai satu KPI per bulan (target dan realisasi), dipakai grafik tren per KPI.
     *
     * @return list<array{month: string, target: float|null, actual: float|null}>
     */
    public function kpiTrend(DepartmentKpi $kpi, CarbonImmutable $month, int $months = 6): array
    {
        return collect(range($months - 1, 0))
            ->map(function (int $back) use ($kpi, $month): array {
                $period = $month->startOfMonth()->subMonthsNoOverflow($back);
                $value = $this->valuesFor($period)->get($kpi->id);

                return [
                    'month' => $period->translatedFormat('M y'),
                    'target' => $value?->target,
                    'actual' => $kpi->source->isAutomatic() ? $this->automaticActual($kpi, $period) : $value?->actual,
                ];
            })
            ->all();
    }

    /**
     * Direksi/IT menyimpan target bulan ini. Nilai kosong menghapus target.
     *
     * @param  array<int|string, mixed>  $targets  id KPI => angka target
     */
    public function saveTargets(User $actor, Department $department, CarbonImmutable $month, array $targets): void
    {
        if (! self::canManageTargets($actor)) {
            throw new BusinessRuleException('Target departemen hanya diatur Direksi atau Tim IT.');
        }

        $kpiIds = $this->kpisOf($department)->pluck('id')->all();

        $this->valuesCache = [];

        DB::transaction(function () use ($actor, $month, $targets, $kpiIds): void {
            foreach ($targets as $kpiId => $target) {
                if (! in_array((int) $kpiId, $kpiIds, true)) {
                    continue;
                }

                $value = $this->valueFor((int) $kpiId, $month->startOfMonth());
                $number = self::parseNumber($target);

                if ($value->target === $number) {
                    continue;
                }

                $value->fill(['target' => $number, 'target_set_by_user_id' => $actor->id])->save();
            }
        });
    }

    /**
     * Kepala departemen menyimpan realisasi bulan ini. KPI otomatis dilewati karena angkanya dihitung sistem.
     *
     * @param  array<int|string, mixed>  $actuals  id KPI => angka realisasi
     * @param  array<int|string, mixed>  $notes  id KPI => catatan
     */
    public function saveActuals(User $actor, Department $department, CarbonImmutable $month, array $actuals, array $notes = []): void
    {
        if (! $this->canFillActuals($actor, $department)) {
            throw new BusinessRuleException('Realisasi hanya diisi Kepala departemen ini, Direksi, atau Tim IT.');
        }

        $period = $month->startOfMonth();

        if ($period->isAfter(CarbonImmutable::now()->startOfMonth())) {
            throw new BusinessRuleException('Realisasi bulan yang belum berjalan belum bisa diisi.');
        }

        $kpis = $this->kpisOf($department)->keyBy('id');

        $this->valuesCache = [];

        DB::transaction(function () use ($actor, $period, $actuals, $notes, $kpis): void {
            foreach ($kpis as $kpiId => $kpi) {
                if ($kpi->source->isAutomatic() || (! array_key_exists($kpiId, $actuals) && ! array_key_exists($kpiId, $notes))) {
                    continue;
                }

                $value = $this->valueFor((int) $kpiId, $period);
                $number = self::parseNumber($actuals[$kpiId] ?? $value->actual);
                $note = trim((string) ($notes[$kpiId] ?? $value->note)) ?: null;

                if ($value->exists && $value->actual === $number && $value->note === $note) {
                    continue;
                }

                $value->fill([
                    'actual' => $number,
                    'note' => $note !== null ? mb_substr($note, 0, 500) : null,
                    'actual_filled_by_user_id' => $actor->id,
                    'actual_filled_at' => now(),
                ])->save();
            }
        });
    }

    /**
     * Menyalin target bulan sebelumnya ke bulan ini untuk KPI yang targetnya masih kosong.
     */
    public function copyPreviousTargets(User $actor, Department $department, CarbonImmutable $month): int
    {
        $previous = $month->startOfMonth()->subMonthNoOverflow();
        $targets = DepartmentKpiValue::query()
            ->whereIn('department_kpi_id', $this->kpisOf($department)->pluck('id'))
            ->whereDate('period', $previous)
            ->whereNotNull('target')
            ->pluck('target', 'department_kpi_id');
        $existing = DepartmentKpiValue::query()
            ->whereIn('department_kpi_id', $targets->keys())
            ->whereDate('period', $month->startOfMonth())
            ->whereNotNull('target')
            ->pluck('department_kpi_id')
            ->all();
        $missing = $targets->except($existing)->all();

        $this->saveTargets($actor, $department, $month, $missing);

        return count($missing);
    }

    /**
     * Persen pencapaian. Untuk KPI "makin rendah makin baik": target ÷ realisasi.
     */
    public static function achievement(KpiDirection $direction, ?float $target, ?float $actual): ?float
    {
        if ($target === null || $actual === null) {
            return null;
        }

        if ($direction === KpiDirection::Higher) {
            return $target > 0 ? round($actual / $target * 100, 1) : null;
        }

        if ($actual <= 0) {
            return 100.0 + ($target > 0 ? 20.0 : 0.0);
        }

        return round(max(0, $target) / $actual * 100, 1);
    }

    public static function statusFor(?float $achievement): string
    {
        if ($achievement === null) {
            return self::STATUS_EMPTY;
        }

        if ($achievement >= 100) {
            return self::STATUS_ACHIEVED;
        }

        return $achievement >= once(fn (): float => (float) Setting::get('department_kpi.near_percent')) ? self::STATUS_NEAR : self::STATUS_BELOW;
    }

    public static function statusLabel(string $status): string
    {
        return match ($status) {
            self::STATUS_ACHIEVED => 'Tercapai',
            self::STATUS_NEAR => 'Hampir',
            self::STATUS_BELOW => 'Kurang',
            default => 'Belum ada data',
        };
    }

    /**
     * Angka dari isian: "1.250.000", "1250000", "97,5" atau "97.5".
     */
    public static function parseNumber(mixed $value): ?float
    {
        if ($value === null) {
            return null;
        }

        if (is_int($value) || is_float($value)) {
            return (float) $value;
        }

        $text = str_replace([' ', 'Rp', 'rp', '%'], '', trim((string) $value));

        if ($text === '') {
            return null;
        }

        if (preg_match('/^-?\d{1,3}(\.\d{3})+(,\d+)?$/', $text) === 1) {
            $text = str_replace(['.', ','], ['', '.'], $text);
        } else {
            $text = str_replace(',', '.', $text);
        }

        return is_numeric($text) ? round((float) $text, 2) : null;
    }

    /**
     * @return Collection<int, DepartmentKpi>
     */
    public function kpisOf(Department $department): Collection
    {
        $this->kpiCache ??= DepartmentKpi::query()->where('is_active', true)->orderBy('sort')->orderBy('id')->get()->groupBy('department_id');

        return $this->kpiCache->get($department->id, collect())->values();
    }

    private function valueFor(int $kpiId, CarbonImmutable $period): DepartmentKpiValue
    {
        return DepartmentKpiValue::query()->where('department_kpi_id', $kpiId)->whereDate('period', $period)->first()
            ?? new DepartmentKpiValue(['department_kpi_id' => $kpiId, 'period' => $period->toDateString()]);
    }

    /**
     * @param  list<array{kpi: DepartmentKpi, achievement: float|null}>  $rows
     */
    private function score(array $rows): ?float
    {
        $weighted = collect($rows)->filter(fn (array $row): bool => $row['achievement'] !== null);
        $weights = $weighted->sum(fn (array $row): int => max(1, $row['kpi']->weight));

        if ($weights === 0) {
            return null;
        }

        return round($weighted->sum(fn (array $row): float => min(self::SCORE_CAP, $row['achievement']) * max(1, $row['kpi']->weight)) / $weights, 1);
    }

    /**
     * Realisasi otomatis untuk departemen KPI beserta bagian di bawahnya.
     */
    private function automaticActual(DepartmentKpi $kpi, CarbonImmutable $period): ?float
    {
        if ($period->isAfter(CarbonImmutable::now()->startOfMonth())) {
            return null;
        }

        $facts = $this->factsFor($period);
        $sum = fn (string $fact): float => (float) collect($this->withDescendants($kpi->department_id, $this->tree()))
            ->sum(fn (int $departmentId): float => $facts[$departmentId][$fact] ?? 0.0);

        $hasAttendance = $sum('present') + $sum('absent') > 0;

        if ($kpi->source === KpiSource::OnTimeRate) {
            $present = $sum('present');

            return $present > 0 ? round(($present - $sum('late')) / $present * 100, 1) : null;
        }

        // Tanpa data absensi sama sekali (misal departemen belum ada karyawannya), angka 0 bukan prestasi: dianggap belum ada data.
        if (! $hasAttendance && in_array($kpi->source, [KpiSource::LateCount, KpiSource::AbsentDays, KpiSource::OvertimeHours], true) && $sum('overtime_hours') == 0) {
            return null;
        }

        return match ($kpi->source) {
            KpiSource::LateCount => $sum('late'),
            KpiSource::AbsentDays => $sum('absent'),
            KpiSource::OvertimeHours => round($sum('overtime_hours'), 1),
            KpiSource::CustomerVisits => $sum('visits'),
            KpiSource::CustomerOrders => $sum('orders'),
            KpiSource::TechnicianReports => $sum('technician_reports'),
            default => null,
        };
    }

    /**
     * Angka sebulan per departemen karyawan (absensi, lembur, kunjungan, laporan teknisi) dalam 4 query untuk semua departemen.
     *
     * @return array<int, array<string, float>>
     */
    private function factsFor(CarbonImmutable $period): array
    {
        $key = $period->format('Y-m');

        if (array_key_exists($key, $this->factsCache)) {
            return $this->factsCache[$key];
        }

        $start = $period->toDateString();
        $end = $period->endOfMonth()->toDateString();
        $facts = [];
        $add = function (?int $departmentId, string $fact, float $amount) use (&$facts): void {
            if ($departmentId !== null) {
                $facts[$departmentId][$fact] = ($facts[$departmentId][$fact] ?? 0.0) + $amount;
            }
        };

        $attendance = DB::table('attendances')->join('employees', 'employees.id', '=', 'attendances.employee_id')
            ->whereBetween('attendances.work_date', [$start, $end])
            ->whereIn('attendances.status', [AttendanceStatus::Present->value, AttendanceStatus::Late->value, AttendanceStatus::FieldDuty->value, AttendanceStatus::Absent->value])
            ->groupBy('employees.department_id', 'attendances.status')
            ->selectRaw('employees.department_id as department_id, attendances.status as status_code, count(*) as total')
            ->get();

        foreach ($attendance as $row) {
            $total = (float) $row->total;
            $add($row->department_id, $row->status_code === AttendanceStatus::Absent->value ? 'absent' : 'present', $total);

            if ($row->status_code === AttendanceStatus::Late->value) {
                $add($row->department_id, 'late', $total);
            }
        }

        $overtime = OvertimeCostReport::query()->join('employees', 'employees.id', '=', 'overtime_participants.employee_id')
            ->whereDate('overtime_requests.work_date', '>=', $start)->whereDate('overtime_requests.work_date', '<=', $end)
            ->groupBy('employees.department_id')
            ->toBase()
            ->select([])
            ->selectRaw('employees.department_id as department_id, sum(overtime_participants.paid_hours) as hours')
            ->get();

        foreach ($overtime as $row) {
            $add($row->department_id, 'overtime_hours', (float) $row->hours);
        }

        $visits = DB::table('customer_visits')->join('employees', 'employees.id', '=', 'customer_visits.employee_id')
            ->whereBetween('customer_visits.captured_at', [$start.' 00:00:00', $end.' 23:59:59'])
            ->groupBy('employees.department_id')
            ->selectRaw('employees.department_id as department_id, count(*) as total, sum(case when customer_visits.outcome = ? then 1 else 0 end) as orders', [VisitOutcome::Ordered->value])
            ->get();

        foreach ($visits as $row) {
            $add($row->department_id, 'visits', (float) $row->total);
            $add($row->department_id, 'orders', (float) $row->orders);
        }

        $reports = DB::table('technician_reports')->join('employees', 'employees.id', '=', 'technician_reports.employee_id')
            ->whereBetween('technician_reports.visit_date', [$start, $end])
            ->groupBy('employees.department_id')
            ->selectRaw('employees.department_id as department_id, count(*) as total')
            ->get();

        foreach ($reports as $row) {
            $add($row->department_id, 'technician_reports', (float) $row->total);
        }

        return $this->factsCache[$key] = $facts;
    }

    /**
     * @return Collection<int, DepartmentKpiValue>
     */
    private function valuesFor(CarbonImmutable $period): Collection
    {
        return $this->valuesCache[$period->format('Y-m')] ??= DepartmentKpiValue::query()
            ->whereDate('period', $period)
            ->get()
            ->keyBy('department_kpi_id');
    }

    /**
     * @param  list<int>  $ids
     */
    private function rememberUserNames(array $ids): void
    {
        $missing = array_values(array_diff($ids, array_keys($this->userNames)));

        if ($missing !== []) {
            $this->userNames += DB::table('users')->whereIn('id', $missing)->pluck('name', 'id')->all();
        }
    }

    /**
     * @return Collection<int, Department>
     */
    private function tree(): Collection
    {
        return $this->treeCache ??= Department::query()->get(['id', 'parent_id']);
    }

    /**
     * @param  Collection<int, Department>  $departments
     * @return list<int>
     */
    private function withDescendants(int $departmentId, Collection $departments): array
    {
        $ids = [$departmentId];
        $queue = [$departmentId];

        while ($queue !== []) {
            $parent = array_shift($queue);

            foreach ($departments->where('parent_id', $parent) as $child) {
                if (! in_array($child->id, $ids, true)) {
                    $ids[] = $child->id;
                    $queue[] = $child->id;
                }
            }
        }

        return $ids;
    }
}
