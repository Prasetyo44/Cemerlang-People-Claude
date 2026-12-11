<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\OvertimeAdditionStatus;
use App\Enums\OvertimeResult;
use App\Enums\OvertimeTiming;
use App\Enums\RequestStatus;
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
        $spl = $request->filled('overtime_request_id') ? OvertimeRequest::query()->findOrFail($request->integer('overtime_request_id')) : null;
        abort_if($spl !== null && ! $this->service->canAddParticipants($spl, $request->user()), 403, 'Anda tidak bisa menambah peserta SPL ini.');
        $existing = $spl?->participants()->pluck('employee_id')->all() ?? [];
        $employees = $this->service->eligibleParticipants($spl?->requester ?? $request->user()->employee, $request->user())
            ->reject(fn (Employee $employee): bool => in_array($employee->id, $existing, true));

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

    /**
     * Menambah orang ke SPL yang sudah diajukan.
     */
    public function addParticipants(Request $request, OvertimeRequest $overtimeRequest): OvertimeRequestResource
    {
        $request->validate([
            'employee_ids' => ['required', 'array', 'min:1', 'max:'.OvertimeService::MAX_PARTICIPANTS],
            'employee_ids.*' => ['integer'],
            'reason' => ['required', 'string', 'min:5', 'max:2000'],
        ], [], ['employee_ids' => 'karyawan', 'reason' => 'alasan penambahan']);

        $this->service->addParticipants($overtimeRequest, $request->user(), array_map('intval', $request->input('employee_ids')), $request->string('reason')->toString());

        return new OvertimeRequestResource($this->loaded($overtimeRequest));
    }

    /**
     * SPL berisi peserta tambahan yang menunggu keputusan pengguna ini.
     */
    public function pendingAdditions(Request $request): AnonymousResourceCollection
    {
        $requests = OvertimeRequest::query()
            ->whereIn('status', [RequestStatus::Pending, RequestStatus::Approved])
            ->whereHas('participants', fn (Builder $participants) => $participants->where('addition_status', OvertimeAdditionStatus::Pending->value))
            ->with(['requester', 'department', 'participants.employee', 'approvalSteps.approver', 'approvalSteps.actedBy'])
            ->latest('work_date')
            ->limit(50)
            ->get()
            ->filter(fn (OvertimeRequest $spl): bool => $this->service->canDecideAdditions($spl, $request->user()))
            ->values();

        return OvertimeRequestResource::collection($requests);
    }

    public function approveAdditions(Request $request, OvertimeRequest $overtimeRequest): OvertimeRequestResource
    {
        $request->validate(['participant_ids' => ['required', 'array', 'min:1'], 'participant_ids.*' => ['integer']], [], ['participant_ids' => 'peserta']);
        $this->service->decideAdditions($overtimeRequest, $request->user(), array_map('intval', $request->input('participant_ids')), true);

        return new OvertimeRequestResource($this->loaded($overtimeRequest));
    }

    public function rejectAdditions(Request $request, OvertimeRequest $overtimeRequest): OvertimeRequestResource
    {
        $request->validate([
            'participant_ids' => ['required', 'array', 'min:1'],
            'participant_ids.*' => ['integer'],
            'note' => ['required', 'string', 'max:2000'],
        ], [], ['participant_ids' => 'peserta', 'note' => 'alasan penolakan']);
        $this->service->decideAdditions($overtimeRequest, $request->user(), array_map('intval', $request->input('participant_ids')), false, $request->string('note')->toString());

        return new OvertimeRequestResource($this->loaded($overtimeRequest));
    }

    private function loaded(OvertimeRequest $overtimeRequest): OvertimeRequest
    {
        return $overtimeRequest->refresh()->load(['requester', 'department', 'participants.employee', 'approvalSteps.approver', 'approvalSteps.actedBy']);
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
