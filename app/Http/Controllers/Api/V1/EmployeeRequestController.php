<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\StoreAbsenceRequest;
use App\Http\Requests\Api\StoreCorrectionRequest;
use App\Http\Resources\EmployeeRequestResource;
use App\Models\EmployeeRequest;
use App\Models\LeaveType;
use App\Services\EmployeeRequestService;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class EmployeeRequestController extends Controller
{
    public function __construct(private EmployeeRequestService $service) {}

    public function index(Request $request): AnonymousResourceCollection
    {
        $requests = $request->user()->employee->requests()
            ->with(['leaveType', 'approvalSteps.approver', 'approvalSteps.actedBy'])
            ->withCount('attachments')
            ->latest()
            ->paginate(20);

        return EmployeeRequestResource::collection($requests);
    }

    public function storeAbsence(StoreAbsenceRequest $request): JsonResponse
    {
        $created = $this->service->submitAbsence(
            $request->user()->employee,
            LeaveType::findOrFail($request->integer('leave_type_id')),
            CarbonImmutable::parse($request->string('start_date')->toString()),
            CarbonImmutable::parse($request->string('end_date')->toString()),
            $request->string('reason')->toString(),
            $request->user(),
            $request->file('attachments', []),
        );

        return (new EmployeeRequestResource($created->load(['leaveType', 'approvalSteps'])))->response()->setStatusCode(201);
    }

    public function storeCorrection(StoreCorrectionRequest $request): JsonResponse
    {
        $date = CarbonImmutable::parse($request->string('work_date')->toString());
        $checkIn = $request->filled('check_in_time') ? $date->setTimeFromTimeString($request->string('check_in_time')->toString()) : null;
        $checkOut = $request->filled('check_out_time')
            ? $date->addDays($request->boolean('check_out_next_day') ? 1 : 0)->setTimeFromTimeString($request->string('check_out_time')->toString())
            : null;

        $created = $this->service->submitCorrection($request->user()->employee, $date, $checkIn, $checkOut, $request->string('reason')->toString(), $request->user());

        return (new EmployeeRequestResource($created->load(['approvalSteps', 'attendanceCorrection'])))->response()->setStatusCode(201);
    }

    public function cancel(Request $request, EmployeeRequest $employeeRequest): EmployeeRequestResource
    {
        abort_unless($employeeRequest->employee_id === $request->user()->employee->id, 404);
        $request->validate(['note' => ['required', 'string', 'max:2000']]);

        return new EmployeeRequestResource($this->service->cancel($employeeRequest, $request->user(), $request->string('note')->toString()));
    }
}
