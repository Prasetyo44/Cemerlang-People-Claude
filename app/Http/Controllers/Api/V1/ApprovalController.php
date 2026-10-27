<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\ApprovalStepStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\DecideApprovalRequest;
use App\Http\Resources\ApprovalStepResource;
use App\Http\Resources\EmployeeRequestResource;
use App\Models\ApprovalStep;
use App\Services\EmployeeRequestService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class ApprovalController extends Controller
{
    public function __construct(private EmployeeRequestService $service) {}

    /**
     * Tahap approval yang menunggu keputusan pengguna ini (sebagai atasan atau lewat perannya, misal HRD).
     */
    public function index(Request $request): AnonymousResourceCollection
    {
        $user = $request->user();
        $employeeId = $user->employee?->id;
        $roles = $user->getRoleNames()->all();

        $steps = ApprovalStep::query()
            ->where('status', ApprovalStepStatus::Pending)
            ->where(fn (Builder $query) => $query
                ->where('approver_employee_id', $employeeId)
                ->orWhereIn('approver_role', $roles))
            ->when($employeeId !== null, fn (Builder $query) => $query->whereHas('employeeRequest', fn (Builder $query) => $query->where('employee_id', '!=', $employeeId)))
            ->with(['employeeRequest.employee', 'employeeRequest.leaveType', 'employeeRequest.attendanceCorrection'])
            ->oldest()
            ->get();

        return ApprovalStepResource::collection($steps);
    }

    public function approve(DecideApprovalRequest $request, ApprovalStep $approvalStep): EmployeeRequestResource
    {
        $result = $this->service->approve($approvalStep, $request->user(), $request->input('note'));

        return new EmployeeRequestResource($result->load('approvalSteps'));
    }

    public function reject(DecideApprovalRequest $request, ApprovalStep $approvalStep): EmployeeRequestResource
    {
        $result = $this->service->reject($approvalStep, $request->user(), (string) $request->input('note'));

        return new EmployeeRequestResource($result->load('approvalSteps'));
    }
}
