<?php

namespace App\Http\Controllers\Api\V1;

use App\Contracts\Approvable;
use App\Enums\ApprovalStepStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\DecideApprovalRequest;
use App\Http\Resources\ApprovalStepResource;
use App\Http\Resources\EmployeeRequestResource;
use App\Http\Resources\OvertimeRequestResource;
use App\Http\Resources\ReimbursementResource;
use App\Models\ApprovalStep;
use App\Models\EmployeeRequest;
use App\Models\OvertimeRequest;
use App\Models\Reimbursement;
use App\Services\ApprovalWorkflow;
use App\Services\FeatureSwitch;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Resources\Json\JsonResource;

class ApprovalController extends Controller
{
    public function __construct(private ApprovalWorkflow $workflow) {}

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
            ->when($employeeId !== null, fn (Builder $query) => $query->where(fn (Builder $query) => $query
                ->whereNull('requester_employee_id')
                ->orWhere('requester_employee_id', '!=', $employeeId)))
            ->whereNotIn('approvable_type', FeatureSwitch::disabledMorphTypes())
            ->with('approvable')
            ->oldest()
            ->get();

        $steps->loadMorph('approvable', [EmployeeRequest::class => ['employee', 'leaveType', 'attendanceCorrection']]);

        return ApprovalStepResource::collection($steps);
    }

    public function approve(DecideApprovalRequest $request, ApprovalStep $approvalStep): JsonResource
    {
        return $this->present($this->workflow->approve($approvalStep, $request->user(), $request->input('note')));
    }

    public function reject(DecideApprovalRequest $request, ApprovalStep $approvalStep): JsonResource
    {
        return $this->present($this->workflow->reject($approvalStep, $request->user(), (string) $request->input('note')));
    }

    /**
     * @param  Approvable&Model  $subject
     */
    private function present(Model $subject): JsonResource
    {
        return match (true) {
            $subject instanceof EmployeeRequest => new EmployeeRequestResource($subject->load('approvalSteps')),
            $subject instanceof Reimbursement => new ReimbursementResource($subject->load(['items', 'approvalSteps'])),
            $subject instanceof OvertimeRequest => new OvertimeRequestResource($subject->load(['requester', 'department', 'participants.employee', 'approvalSteps'])),
            default => new JsonResource(['id' => $subject->getKey(), 'code' => $subject->code, 'status' => $subject->status->value]),
        };
    }
}
