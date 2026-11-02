<?php

namespace App\Services;

use App\Enums\PositionLevel;
use App\Enums\VisitOutcome;
use App\Models\CustomerVisit;
use App\Models\Department;
use App\Models\Employee;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * Pantauan kunjungan per tim sales (misal Sales Industri dan Sales Retail) untuk Direksi/GM, HRD, dan atasan tim.
 * Tim = departemen yang ditandai "Tim sales" beserta bagian-bagiannya.
 */
class SalesMonitor
{
    /**
     * Hasil kunjungan yang masih menunggu tindak lanjut sampai ada kunjungan berikutnya ke customer yang sama.
     *
     * @var list<VisitOutcome>
     */
    public const PENDING_OUTCOMES = [VisitOutcome::NeedsFollowUp, VisitOutcome::RevisitNeeded, VisitOutcome::PicUnavailable];

    public static function seesEverything(User $user): bool
    {
        return $user->isHrd() || $user->hasRole(User::ROLE_DIRECTOR);
    }

    /**
     * Tim yang boleh dilihat: semua untuk Direksi/HRD; untuk Kepala ke atas, tim yang anggotanya ada di bawahnya. Staff sales tidak melihat halaman ini.
     *
     * @return Collection<int, Department>
     */
    public function teamsFor(User $user): Collection
    {
        $teams = Department::query()->where('is_sales_team', true)->where('is_active', true)->orderBy('name')->get();

        if (self::seesEverything($user)) {
            return $teams->values();
        }

        if (($user->employee?->positionLevel()->value ?? 0) < PositionLevel::Kepala->value) {
            return collect();
        }

        return $teams->filter(fn (Department $team): bool => $this->membersOf($team, $user)->isNotEmpty())->values();
    }

    /**
     * Anggota aktif tim (termasuk bagian di bawahnya) yang boleh dilihat pengguna.
     *
     * @return Collection<int, Employee>
     */
    public function membersOf(Department $team, User $viewer): Collection
    {
        return Employee::query()
            ->with(['position', 'supervisor', 'department'])
            ->where('is_active', true)
            ->whereIn('department_id', $this->departmentIds($team))
            ->when(! self::seesEverything($viewer), fn ($query) => $query->whereIn('id', $viewer->visibleEmployeeIds()))
            ->orderBy('name')
            ->get();
    }

    /**
     * @return array{
     *     leaders: list<string>,
     *     stats: array{members: int, visited: int, visits: int, orders: int, overdue: int, week_visits: int},
     *     rows: list<array{employee: Employee, visits: int, orders: int, first_at: ?CarbonImmutable, last_at: ?CarbonImmutable, last_customer: ?string, last_outcome: ?string, week_visits: int, overdue: int, map_url: ?string}>,
     *     overdue: Collection<int, CustomerVisit>,
     *     points: list<array{lat: float, lng: float, name: string, customer: string, time: string, outcome: string, map_url: string}>
     * }
     */
    public function summary(Department $team, User $viewer, CarbonImmutable $date): array
    {
        $members = $this->membersOf($team, $viewer);
        $salesPeople = $members->filter(fn (Employee $employee): bool => $employee->positionLevel()->value < PositionLevel::Kepala->value);
        $tracked = $salesPeople->isNotEmpty() ? $salesPeople : $members;
        $ids = $tracked->pluck('id')->all();

        $dayVisits = CustomerVisit::query()->whereIn('employee_id', $ids)->whereDate('captured_at', $date)->orderBy('captured_at')->get()->groupBy('employee_id');
        $weekCounts = CustomerVisit::query()->whereIn('employee_id', $ids)
            ->whereBetween('captured_at', [$date->subDays(6)->startOfDay(), $date->endOfDay()])
            ->selectRaw('employee_id, COUNT(*) as total')->groupBy('employee_id')->pluck('total', 'employee_id');
        $overdue = $this->overdueFollowUps($ids, $date);
        $overdueCounts = $overdue->countBy('employee_id');

        $rows = $tracked->map(function (Employee $employee) use ($dayVisits, $weekCounts, $overdueCounts): array {
            /** @var Collection<int, CustomerVisit> $visits */
            $visits = $dayVisits->get($employee->id, collect());
            $last = $visits->last();

            return [
                'employee' => $employee,
                'visits' => $visits->count(),
                'orders' => $visits->where('outcome', VisitOutcome::Ordered)->count(),
                'first_at' => $visits->first()?->captured_at,
                'last_at' => $last?->captured_at,
                'last_customer' => $last?->customer_name,
                'last_outcome' => $last?->outcome?->getLabel(),
                'week_visits' => (int) ($weekCounts[$employee->id] ?? 0),
                'overdue' => (int) ($overdueCounts[$employee->id] ?? 0),
                'map_url' => $last?->mapUrl(),
            ];
        })->sortBy([['visits', 'asc'], ['employee.name', 'asc']])->values();

        $leaders = $members->filter(fn (Employee $employee): bool => $employee->positionLevel()->value >= PositionLevel::Kepala->value)
            ->merge($salesPeople->pluck('supervisor')->filter())
            ->unique('id')
            ->reject(fn (Employee $leader): bool => in_array($leader->id, $ids, true))
            ->map(fn (Employee $leader): string => $leader->name)
            ->values()->all();

        $points = $dayVisits->flatten()
            ->filter(fn (CustomerVisit $visit): bool => $visit->latitude !== null && $visit->longitude !== null)
            ->map(fn (CustomerVisit $visit): array => [
                'lat' => (float) $visit->latitude,
                'lng' => (float) $visit->longitude,
                'name' => (string) $tracked->firstWhere('id', $visit->employee_id)?->name,
                'customer' => $visit->customer_name,
                'time' => $visit->captured_at->format('H:i'),
                'outcome' => (string) $visit->outcome?->getLabel(),
                'map_url' => $visit->mapUrl(),
            ])->values()->all();

        return [
            'leaders' => $leaders,
            'stats' => [
                'members' => $tracked->count(),
                'visited' => $rows->where('visits', '>', 0)->count(),
                'visits' => $rows->sum('visits'),
                'orders' => $rows->sum('orders'),
                'overdue' => $overdue->count(),
                'week_visits' => $rows->sum('week_visits'),
            ],
            'rows' => $rows->all(),
            'overdue' => $overdue,
            'points' => $points,
        ];
    }

    /**
     * Kunjungan dengan tanggal tindak lanjut yang sudah lewat dan belum ada kunjungan lagi ke customer yang sama.
     *
     * @param  list<int>  $employeeIds
     * @return Collection<int, CustomerVisit>
     */
    public function overdueFollowUps(array $employeeIds, CarbonImmutable $date): Collection
    {
        return CustomerVisit::query()
            ->with('employee')
            ->whereIn('employee_id', $employeeIds)
            ->whereIn('outcome', self::PENDING_OUTCOMES)
            ->whereNotNull('follow_up_on')
            ->whereDate('follow_up_on', '<', $date)
            ->whereNotExists(fn ($query) => $query->selectRaw('1')
                ->from('customer_visits as later')
                ->whereColumn('later.customer_name', 'customer_visits.customer_name')
                ->whereColumn('later.captured_at', '>', 'customer_visits.captured_at'))
            ->orderBy('follow_up_on')
            ->limit(50)
            ->get();
    }

    /**
     * @return list<int>
     */
    private function departmentIds(Department $team): array
    {
        $ids = [$team->id];
        $frontier = [$team->id];

        while ($frontier !== []) {
            $frontier = Department::query()->whereIn('parent_id', $frontier)->pluck('id')->all();
            $ids = [...$ids, ...$frontier];
        }

        return $ids;
    }
}
