<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\RepairAssetCondition;
use App\Enums\RepairAssetType;
use App\Enums\RepairMethod;
use App\Enums\RepairPriority;
use App\Enums\RepairTicketStatus;
use App\Http\Controllers\Controller;
use App\Http\Resources\RepairTicketResource;
use App\Models\Employee;
use App\Models\RepairTicket;
use App\Models\User;
use App\Services\RepairTicketService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

/**
 * E-Tiket perbaikan dari HP: laporan kerusakan oleh Kepala, lalu teknisi Maintenance menentukan penanganan,
 * mencatat perkembangan dengan foto, dan melaporkan hasil; pemohon memverifikasi.
 */
class RepairTicketController extends Controller
{
    public function __construct(private RepairTicketService $service) {}

    /**
     * Tiket yang perlu perhatian pengguna ini: yang ia ajukan, yang ia kerjakan, dan (untuk teknisi) semua tiket yang masih berjalan.
     */
    public function index(Request $request): AnonymousResourceCollection
    {
        /** @var User $user */
        $user = $request->user();
        $employeeId = $user->employee?->id;
        $isHandler = RepairTicketService::isHandler($user);
        $open = $request->string('filter')->toString() !== 'selesai';

        $tickets = RepairTicket::query()
            ->with(['requester', 'department', 'pic'])
            ->where(fn (Builder $query) => $query
                ->where('requester_employee_id', $employeeId)
                ->orWhere('pic_employee_id', $employeeId)
                ->when($isHandler, fn (Builder $query) => $query->orWhereIn('status', RepairTicketStatus::open())))
            ->when($open, fn (Builder $query) => $query->whereIn('status', RepairTicketStatus::open()))
            ->when(! $open, fn (Builder $query) => $query->whereIn('status', [RepairTicketStatus::Done, RepairTicketStatus::Cancelled]))
            ->orderByRaw('CASE WHEN pic_employee_id = ? THEN 0 ELSE 1 END', [$employeeId ?? 0])
            ->latest('updated_at')
            ->paginate(30);

        return RepairTicketResource::collection($tickets);
    }

    public function options(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $forOthers = RepairTicketService::canSubmitForOthers($user);
        $enum = fn (array $cases): array => array_map(fn ($case): array => ['value' => $case->value, 'label' => $case->getLabel()], $cases);

        return response()->json([
            'can_submit' => RepairTicketService::canSubmit($user),
            'is_technician' => RepairTicketService::isHandler($user),
            'can_submit_for_others' => $forOthers,
            'requesters' => $forOthers
                ? RepairTicketService::requesterOptions()->with('department')->orderBy('name')->get()
                    ->map(fn (Employee $employee): array => ['id' => $employee->id, 'name' => $employee->name.($employee->department ? ' · '.$employee->department->name : '')])->values()
                : [],
            'default_requester_id' => RepairTicketService::isTechnician($user) ? ($user->employee?->supervisor_id ?? $user->employee?->id) : $user->employee?->id,
            'asset_types' => $enum(RepairAssetType::cases()),
            'priorities' => $enum(RepairPriority::cases()),
            'conditions' => $enum(RepairAssetCondition::cases()),
            'methods' => $enum(RepairMethod::cases()),
            'technicians' => RepairTicketService::technicians()->orderBy('name')->get()
                ->map(fn (Employee $employee): array => ['id' => $employee->id, 'name' => $employee->name])->values(),
            'max_photos' => RepairTicketService::MAX_PHOTOS,
        ]);
    }

    public function show(Request $request, RepairTicket $repairTicket): RepairTicketResource
    {
        Gate::authorize('view', $repairTicket);

        return new RepairTicketResource($repairTicket->load(['requester', 'department', 'pic', 'events']));
    }

    public function store(Request $request): JsonResponse
    {
        $ticket = $this->service->submit($this->validatedReport($request), $request->file('photos', []), $request->user());

        return $this->detail($ticket)->response()->setStatusCode(201);
    }

    /**
     * Ubah laporan yang belum diperiksa Maintenance. Foto yang dikirim ditambahkan ke foto sebelumnya.
     */
    public function update(Request $request, RepairTicket $repairTicket): RepairTicketResource
    {
        $this->service->update($repairTicket, $this->validatedReport($request), $request->file('photos', []), $request->user());

        return $this->detail($repairTicket);
    }

    /**
     * @return array<string, mixed>
     */
    private function validatedReport(Request $request): array
    {
        return $request->validate([
            'asset_type' => ['required', Rule::enum(RepairAssetType::class)],
            'asset_name' => ['required', 'string', 'max:150'],
            'asset_code' => ['required', 'string', 'max:60'],
            'location' => ['required', 'string', 'max:150'],
            'incident_date' => ['required', 'date'],
            'priority' => ['required', Rule::enum(RepairPriority::class)],
            'asset_condition' => ['required', Rule::enum(RepairAssetCondition::class)],
            'description' => ['required', 'string', 'max:2000'],
            'impact' => ['required', 'string', 'max:1000'],
            'contact' => ['required', 'string', 'max:100'],
            'requester_employee_id' => ['nullable', 'integer'],
            ...$this->photoRules(),
        ]);
    }

    public function assess(Request $request, RepairTicket $repairTicket): RepairTicketResource
    {
        $data = $request->validate([
            'method' => ['required', Rule::enum(RepairMethod::class)],
            'diagnosis' => ['required', 'string', 'max:2000'],
            'plan' => ['required', 'string', 'max:2000'],
            'pic_employee_id' => ['required', 'integer'],
            'target_date' => ['required', 'date'],
            'estimated_cost' => ['nullable', 'integer', 'min:0'],
            'vendor' => ['nullable', 'string', 'max:150'],
            'vendor_contact' => ['nullable', 'string', 'max:100'],
            'vendor_handover' => ['nullable', 'string', 'max:255'],
        ]);

        $this->service->assess($repairTicket, $request->user(), $data);

        return $this->detail($repairTicket);
    }

    public function progress(Request $request, RepairTicket $repairTicket): RepairTicketResource
    {
        $request->validate(['note' => ['required', 'string', 'max:2000'], ...$this->photoRules()]);

        $this->service->addProgress($repairTicket, $request->user(), $request->string('note')->toString(), $request->file('photos', []));

        return $this->detail($repairTicket);
    }

    public function complete(Request $request, RepairTicket $repairTicket): RepairTicketResource
    {
        $data = $request->validate([
            'work_done' => ['required', 'string', 'max:2000'],
            'test_result' => ['required', 'string', 'max:2000'],
            'actual_cost' => ['nullable', 'integer', 'min:0'],
            ...$this->photoRules(),
        ]);

        $this->service->complete($repairTicket, $request->user(), $data, $request->file('photos', []));

        return $this->detail($repairTicket);
    }

    public function verify(Request $request, RepairTicket $repairTicket): RepairTicketResource
    {
        $request->validate(['accepted' => ['required', 'boolean'], 'note' => ['required', 'string', 'max:2000']]);

        $this->service->verify($repairTicket, $request->user(), $request->boolean('accepted'), $request->string('note')->toString());

        return $this->detail($repairTicket);
    }

    public function cancel(Request $request, RepairTicket $repairTicket): RepairTicketResource
    {
        $request->validate(['note' => ['required', 'string', 'max:2000']]);

        $this->service->cancel($repairTicket, $request->user(), $request->string('note')->toString());

        return $this->detail($repairTicket);
    }

    /**
     * @return array<string, list<string>>
     */
    private function photoRules(): array
    {
        return [
            'photos' => ['nullable', 'array', 'max:'.RepairTicketService::MAX_PHOTOS],
            'photos.*' => ['image', 'max:8192'],
        ];
    }

    private function detail(RepairTicket $ticket): RepairTicketResource
    {
        return new RepairTicketResource($ticket->refresh()->load(['requester', 'department', 'pic', 'events']));
    }
}
