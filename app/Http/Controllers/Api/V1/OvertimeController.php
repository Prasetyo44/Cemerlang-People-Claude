<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\OvertimeResult;
use App\Enums\OvertimeTiming;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\RecordOvertimeResultRequest;
use App\Http\Requests\Api\StoreOvertimeRequest;
use App\Http\Resources\OvertimeParticipantResource;
use App\Http\Resources\OvertimeRequestResource;
use App\Models\Employee;
use App\Models\OvertimeParticipant;
use App\Models\OvertimeRequest;
use App\Models\OvertimeType;
use App\Services\OvertimeService;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class OvertimeController extends Controller
{
    public function __construct(private OvertimeService $service) {}

    /**
     * SPL yang diajukan atau diikuti pengguna ini.
     */
    public function index(Request $request): AnonymousResourceCollection
    {
        $employeeId = $request->user()->employee->id;

        $requests = OvertimeRequest::query()
            ->where(fn (Builder $query) => $query
                ->where('requester_employee_id', $employeeId)
                ->orWhereHas('participants', fn (Builder $participants) => $participants->where('employee_id', $employeeId)))
            ->with(['requester', 'department', 'participants.employee', 'approvalSteps.approver', 'approvalSteps.actedBy'])
            ->latest('work_date')
            ->paginate(20);

        return OvertimeRequestResource::collection($requests);
    }

    /**
     * Karyawan yang boleh dimasukkan ke SPL oleh kepala bagian ini.
     */
    public function participants(Request $request): JsonResponse
    {
        $employees = $this->service->eligibleParticipants($request->user()->employee, $request->user());

        return response()->json([
            'data' => $employees->map(fn (Employee $employee): array => [
                'id' => $employee->id,
                'nik' => $employee->nik,
                'name' => $employee->name,
                'department' => $employee->department?->name,
            ])->values(),
            'overtime_types' => OvertimeType::query()->where('is_active', true)->orderByDesc('is_default')->orderBy('name')->get()
                ->map(fn (OvertimeType $type): array => ['id' => $type->id, 'name' => $type->name, 'summary' => $type->summary(), 'is_default' => $type->is_default])->values(),
        ]);
    }

    public function store(StoreOvertimeRequest $request): JsonResponse
    {
        $created = $this->service->submit(
            $request->user()->employee,
            $request->user(),
            CarbonImmutable::parse($request->string('work_date')->toString()),
            $request->enum('timing', OvertimeTiming::class),
            $request->string('start_time')->toString(),
            $request->string('end_time')->toString(),
            $request->integer('break_minutes'),
            $request->string('work_description')->toString(),
            $request->string('location')->toString(),
            array_map('intval', $request->input('participant_ids')),
            $request->filled('overtime_type_id') ? OvertimeType::query()->findOrFail($request->integer('overtime_type_id')) : null,
        );

        return (new OvertimeRequestResource($created->load(['requester', 'department', 'participants.employee', 'approvalSteps'])))->response()->setStatusCode(201);
    }

    public function cancel(Request $request, OvertimeRequest $overtimeRequest): OvertimeRequestResource
    {
        $request->validate(['note' => ['required', 'string', 'max:2000']]);

        return new OvertimeRequestResource($this->service->cancel($overtimeRequest, $request->user(), $request->string('note')->toString()));
    }

    public function recordResult(RecordOvertimeResultRequest $request, OvertimeParticipant $overtimeParticipant): OvertimeParticipantResource
    {
        $participant = $this->service->recordResult(
            $overtimeParticipant,
            $request->user(),
            $request->enum('result', OvertimeResult::class),
            $request->string('note')->toString(),
            $request->input('follow_up'),
            $request->filled('quantity') ? (float) $request->input('quantity') : null,
        );

        return new OvertimeParticipantResource($participant->load('employee'));
    }
}
