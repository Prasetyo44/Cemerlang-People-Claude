<?php

namespace App\Providers;

use App\Models\ApprovalRule;
use App\Models\Attendance;
use App\Models\AttendanceMachine;
use App\Models\Branch;
use App\Models\Department;
use App\Models\Employee;
use App\Models\EmployeeRequest;
use App\Models\Holiday;
use App\Models\LeaveBalance;
use App\Models\LeaveType;
use App\Models\Position;
use App\Models\Shift;
use App\Models\User;
use App\Policies\AttendancePolicy;
use App\Policies\EmployeePolicy;
use App\Policies\EmployeeRequestPolicy;
use App\Policies\HrdManagedPolicy;
use App\Policies\SuperAdminPolicy;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        Relation::morphMap([
            'employee_request' => EmployeeRequest::class,
        ]);

        foreach ([Branch::class, Department::class, Position::class, Shift::class, Holiday::class, LeaveType::class, LeaveBalance::class, ApprovalRule::class] as $model) {
            Gate::policy($model, HrdManagedPolicy::class);
        }

        Gate::policy(User::class, SuperAdminPolicy::class);
        Gate::policy(AttendanceMachine::class, SuperAdminPolicy::class);
        Gate::policy(Employee::class, EmployeePolicy::class);
        Gate::policy(Attendance::class, AttendancePolicy::class);
        Gate::policy(EmployeeRequest::class, EmployeeRequestPolicy::class);
    }
}
