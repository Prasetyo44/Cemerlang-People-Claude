<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\AttendanceStatus;
use App\Enums\EmployeeLoanStatus;
use App\Enums\PurchaseStatus;
use App\Enums\RepairTicketStatus;
use App\Filament\Pages\ApprovalInbox;
use App\Filament\Widgets\TodayAttendanceStats;
use App\Http\Controllers\Controller;
use App\Models\Attendance;
use App\Models\CustomerVisit;
use App\Models\Department;
use App\Models\Employee;
use App\Models\EmployeeLoan;
use App\Models\GatePass;
use App\Models\PurchaseRequest;
use App\Models\RepairTicket;
use App\Models\User;
use App\Services\SalesMonitor;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Ringkasan untuk atasan, HRD, GM, dan Direksi di HP: absensi tim hari ini, hal yang menunggu tindakan,
 * dan pantauan kunjungan tim sales.
 */
class ManagerOverviewController extends Controller
{
    public function __construct(private SalesMonitor $salesMonitor) {}

    public static function canSeeTeam(User $user): bool
    {
        return $user->hasRole(User::ROLE_DIRECTOR) || TodayAttendanceStats::scopeEmployeeIds($user) !== [];
    }

    public static function canSeeSales(User $user): bool
    {
        return SalesMonitor::seesEverything($user) || app(SalesMonitor::class)->teamsFor($user)->isNotEmpty();
    }

    public function team(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        abort_unless(self::canSeeTeam($user), 403, 'Ringkasan tim untuk atasan, HRD, dan Direksi.');

        $ids = $user->hasRole(User::ROLE_DIRECTOR) ? null : TodayAttendanceStats::scopeEmployeeIds($user);
        $employees = Employee::query()->with('department')->where('is_active', true)->when($ids !== null, fn ($query) => $query->whereKey($ids))->orderBy('name')->get();
        $today = Attendance::query()->whereDate('work_date', today())->whereIn('employee_id', $employees->pluck('id'))->get()->keyBy('employee_id');
        $count = fn (AttendanceStatus ...$statuses): int => $today->filter(fn (Attendance $attendance): bool => in_array($attendance->status, $statuses, true))->count();
        $person = fn (Employee $employee): array => ['name' => $employee->name, 'department' => $employee->department?->name];
        $employeeId = $user->employee?->id ?? 0;
        $seesCompany = $user->isHrd() || $user->hasRole(User::ROLE_DIRECTOR);

        return response()->json([
            'scope' => $ids === null ? 'Seluruh karyawan' : 'Tim Anda',
            'attendance' => [
                'total' => $employees->count(),
                'present' => $count(AttendanceStatus::Present, AttendanceStatus::Late, AttendanceStatus::FieldDuty),
                'late' => $count(AttendanceStatus::Late),
                'away' => $count(AttendanceStatus::Leave, AttendanceStatus::Permission, AttendanceStatus::Sick),
                'not_yet' => max(0, $employees->count() - $today->count()),
            ],
            'late_people' => $employees->filter(fn (Employee $employee): bool => $today->get($employee->id)?->status === AttendanceStatus::Late)
                ->map(fn (Employee $employee): array => [...$person($employee), 'time' => $today->get($employee->id)?->check_in_at?->format('H:i')])->values()->take(50),
            'not_yet_people' => $employees->reject(fn (Employee $employee): bool => $today->has($employee->id))->map($person)->values()->take(50),
            'waiting' => [
                'approvals' => ApprovalInbox::pendingStepsFor($user)->count(),
                'purchases' => PurchaseRequest::query()->where('requester_employee_id', '!=', $employeeId)->where(fn ($query) => $query
                    ->where(fn ($query) => $query->where('status', PurchaseStatus::AwaitingSupervisor)->where('supervisor_employee_id', $employeeId))
                    ->orWhere(fn ($query) => $query->where('status', PurchaseStatus::AwaitingDirector)->where('final_approver_employee_id', $employeeId)))->count(),
                'loans' => $user->hasRole(User::ROLE_DIRECTOR) ? EmployeeLoan::query()->where('status', EmployeeLoanStatus::Pending)->where('employee_id', '!=', $employeeId)->count() : 0,
            ],
            'company' => $seesCompany ? [
                'open_repairs' => RepairTicket::query()->whereIn('status', RepairTicketStatus::open())->count(),
                'outside_now' => GatePass::query()->outside()->count(),
                'purchases_in_process' => PurchaseRequest::query()->whereIn('status', [PurchaseStatus::Approved, PurchaseStatus::Processing, PurchaseStatus::Ordered])->count(),
                'visits_today' => CustomerVisit::query()->whereDate('captured_at', today())->count(),
            ] : null,
        ]);
    }

    public function sales(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        abort_unless(self::canSeeSales($user), 403, 'Pantauan sales untuk Direksi/GM, HRD, dan atasan tim sales.');

        $teams = $this->salesMonitor->teamsFor($user);
        $team = $teams->firstWhere('id', $request->integer('team_id')) ?? $teams->first();
        $date = $request->filled('date') ? CarbonImmutable::parse($request->string('date')->toString())->startOfDay() : CarbonImmutable::today();
        $summary = $team instanceof Department ? $this->salesMonitor->summary($team, $user, $date) : null;

        return response()->json([
            'teams' => $teams->map(fn (Department $department): array => ['id' => $department->id, 'name' => $department->name])->values(),
            'team_id' => $team?->id,
            'date' => $date->toDateString(),
            'leaders' => $summary['leaders'] ?? [],
            'stats' => $summary['stats'] ?? null,
            'rows' => collect($summary['rows'] ?? [])->map(fn (array $row): array => [
                'name' => $row['employee']->name,
                'position' => $row['employee']->position?->name,
                'visits' => $row['visits'],
                'orders' => $row['orders'],
                'first_at' => $row['first_at']?->toIso8601String(),
                'last_at' => $row['last_at']?->toIso8601String(),
                'last_customer' => $row['last_customer'],
                'last_outcome' => $row['last_outcome'],
                'week_visits' => $row['week_visits'],
                'overdue' => $row['overdue'],
                'map_url' => $row['map_url'],
            ])->values(),
            'overdue' => collect($summary['overdue'] ?? [])->map(fn (CustomerVisit $visit): array => [
                'employee' => $visit->employee?->name,
                'customer' => $visit->customer_name,
                'follow_up_on' => $visit->follow_up_on?->toDateString(),
                'outcome' => $visit->outcome?->getLabel(),
            ])->values(),
        ]);
    }
}
