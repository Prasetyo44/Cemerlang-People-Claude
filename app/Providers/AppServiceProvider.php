<?php

namespace App\Providers;

use App\Exceptions\BusinessRuleException;
use App\Models\Announcement;
use App\Models\ApprovalRule;
use App\Models\Attendance;
use App\Models\AttendanceMachine;
use App\Models\Branch;
use App\Models\Candidate;
use App\Models\CollectiveLeave;
use App\Models\CustomerVisit;
use App\Models\Department;
use App\Models\DepartmentKpi;
use App\Models\Employee;
use App\Models\EmployeeBiodata;
use App\Models\EmployeeExit;
use App\Models\EmployeeLoan;
use App\Models\EmployeePayrollProfile;
use App\Models\EmployeeRequest;
use App\Models\EmploymentContract;
use App\Models\GatePass;
use App\Models\GuestVisit;
use App\Models\Holiday;
use App\Models\HrLetter;
use App\Models\InventoryItem;
use App\Models\InventoryLoan;
use App\Models\JobVacancy;
use App\Models\KpiTemplate;
use App\Models\LeaveBalance;
use App\Models\LeaveType;
use App\Models\OvertimeRequest;
use App\Models\OvertimeType;
use App\Models\PayrollAdjustment;
use App\Models\PayrollLine;
use App\Models\PayrollRun;
use App\Models\PerformanceReview;
use App\Models\PeriodLock;
use App\Models\Position;
use App\Models\PurchaseRequest;
use App\Models\Reimbursement;
use App\Models\ReimbursementItem;
use App\Models\RepairTicket;
use App\Models\Review360Cycle;
use App\Models\SecurityAttendance;
use App\Models\SecurityGuard;
use App\Models\SecurityHandover;
use App\Models\SecurityPostItem;
use App\Models\Shift;
use App\Models\StationeryItem;
use App\Models\StationeryRequest;
use App\Models\SupplierVehicleCheck;
use App\Models\TechnicianReport;
use App\Models\User;
use App\Policies\AnnouncementPolicy;
use App\Policies\AttendancePolicy;
use App\Policies\CustomerVisitPolicy;
use App\Policies\DepartmentKpiPolicy;
use App\Policies\EmployeeBiodataPolicy;
use App\Policies\EmployeeExitPolicy;
use App\Policies\EmployeeLoanPolicy;
use App\Policies\EmployeePayrollProfilePolicy;
use App\Policies\EmployeePolicy;
use App\Policies\EmployeeRequestPolicy;
use App\Policies\EmploymentContractPolicy;
use App\Policies\GatePassPolicy;
use App\Policies\GuestVisitPolicy;
use App\Policies\HrdManagedPolicy;
use App\Policies\HrLetterPolicy;
use App\Policies\InventoryItemPolicy;
use App\Policies\InventoryLoanPolicy;
use App\Policies\OvertimeRequestPolicy;
use App\Policies\OvertimeTypePolicy;
use App\Policies\PayrollAdjustmentPolicy;
use App\Policies\PayrollRunPolicy;
use App\Policies\PerformanceReviewPolicy;
use App\Policies\PurchaseRequestPolicy;
use App\Policies\ReimbursementPolicy;
use App\Policies\RepairTicketPolicy;
use App\Policies\Review360CyclePolicy;
use App\Policies\SecurityHandoverPolicy;
use App\Policies\SecurityPostItemPolicy;
use App\Policies\StationeryRequestPolicy;
use App\Policies\SuperAdminPolicy;
use App\Policies\SupplierVehicleCheckPolicy;
use App\Policies\SystemRulePolicy;
use App\Policies\TechnicianReportPolicy;
use App\Services\DepartmentPerformance;
use App\Services\MenuAccess;
use App\Services\ShiftRoster;
use Filament\Notifications\Notification;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;
use Throwable;

use function Livewire\on;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->scoped(DepartmentPerformance::class);
        $this->app->scoped(ShiftRoster::class);

        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        on('exception', function ($component, Throwable $exception, callable $stopPropagation): void {
            if ($exception instanceof BusinessRuleException) {
                Notification::make()->title($exception->getMessage())->danger()->persistent()->send();
                $stopPropagation();
            }
        });

        Relation::morphMap([
            'employee_request' => EmployeeRequest::class,
            'overtime_request' => OvertimeRequest::class,
            'reimbursement' => Reimbursement::class,
            'reimbursement_item' => ReimbursementItem::class,
            'customer_visit' => CustomerVisit::class,
            'technician_report' => TechnicianReport::class,
            'inventory_item' => InventoryItem::class,
            'inventory_loan' => InventoryLoan::class,
            'repair_ticket' => RepairTicket::class,
            'purchase_request' => PurchaseRequest::class,
            'candidate' => Candidate::class,
            'gate_pass' => GatePass::class,
            'supplier_vehicle_check' => SupplierVehicleCheck::class,
            'employee_biodata' => EmployeeBiodata::class,
        ]);

        foreach ([Branch::class, Department::class, Position::class, Shift::class, Holiday::class, LeaveType::class, LeaveBalance::class, CollectiveLeave::class, StationeryItem::class, KpiTemplate::class, Candidate::class, JobVacancy::class, SecurityGuard::class, SecurityAttendance::class, PeriodLock::class] as $model) {
            Gate::policy($model, HrdManagedPolicy::class);
        }

        Gate::before(function (User $user, string $ability, array $arguments): ?bool {
            $subject = $arguments[0] ?? null;
            $class = is_object($subject) ? $subject::class : (is_string($subject) && class_exists($subject) ? $subject : null);
            $feature = $class === null ? null : MenuAccess::featureForModel($class);

            return $feature !== null && ! MenuAccess::allows($user, $feature) ? false : null;
        });

        Gate::policy(ApprovalRule::class, SystemRulePolicy::class);
        Gate::policy(OvertimeType::class, OvertimeTypePolicy::class);
        Gate::policy(User::class, SuperAdminPolicy::class);
        Gate::policy(PayrollAdjustment::class, PayrollAdjustmentPolicy::class);
        Gate::policy(EmployeeLoan::class, EmployeeLoanPolicy::class);
        Gate::policy(HrLetter::class, HrLetterPolicy::class);
        Gate::policy(EmploymentContract::class, EmploymentContractPolicy::class);
        Gate::policy(EmployeeExit::class, EmployeeExitPolicy::class);
        Gate::policy(DepartmentKpi::class, DepartmentKpiPolicy::class);
        Gate::policy(GatePass::class, GatePassPolicy::class);
        Gate::policy(SecurityHandover::class, SecurityHandoverPolicy::class);
        Gate::policy(SecurityPostItem::class, SecurityPostItemPolicy::class);
        Gate::policy(SupplierVehicleCheck::class, SupplierVehicleCheckPolicy::class);
        Gate::policy(GuestVisit::class, GuestVisitPolicy::class);
        Gate::policy(EmployeeBiodata::class, EmployeeBiodataPolicy::class);
        Gate::policy(AttendanceMachine::class, SuperAdminPolicy::class);
        Gate::policy(Employee::class, EmployeePolicy::class);
        Gate::policy(Attendance::class, AttendancePolicy::class);
        Gate::policy(EmployeeRequest::class, EmployeeRequestPolicy::class);
        Gate::policy(OvertimeRequest::class, OvertimeRequestPolicy::class);
        Gate::policy(Reimbursement::class, ReimbursementPolicy::class);
        Gate::policy(ReimbursementItem::class, ReimbursementPolicy::class);
        Gate::policy(CustomerVisit::class, CustomerVisitPolicy::class);
        Gate::policy(TechnicianReport::class, TechnicianReportPolicy::class);
        Gate::policy(EmployeePayrollProfile::class, EmployeePayrollProfilePolicy::class);
        Gate::policy(PayrollRun::class, PayrollRunPolicy::class);
        Gate::policy(PayrollLine::class, PayrollRunPolicy::class);
        Gate::policy(Announcement::class, AnnouncementPolicy::class);
        Gate::policy(InventoryItem::class, InventoryItemPolicy::class);
        Gate::policy(InventoryLoan::class, InventoryLoanPolicy::class);
        Gate::policy(StationeryRequest::class, StationeryRequestPolicy::class);
        Gate::policy(RepairTicket::class, RepairTicketPolicy::class);
        Gate::policy(PurchaseRequest::class, PurchaseRequestPolicy::class);
        Gate::policy(PerformanceReview::class, PerformanceReviewPolicy::class);
        Gate::policy(Review360Cycle::class, Review360CyclePolicy::class);
    }
}
