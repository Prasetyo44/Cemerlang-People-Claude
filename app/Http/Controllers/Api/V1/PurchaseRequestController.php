<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\PositionLevel;
use App\Enums\PurchaseCategory;
use App\Enums\PurchaseStatus;
use App\Enums\RepairMethod;
use App\Enums\RepairTicketStatus;
use App\Http\Controllers\Controller;
use App\Http\Resources\PurchaseRequestResource;
use App\Models\PurchaseRequest;
use App\Models\RepairTicket;
use App\Models\User;
use App\Services\PurchaseService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

/**
 * Purchase dari HP: pengaju membuat dan memantau pengajuan; Kepala lalu GM/Direksi menyetujui atau menolak.
 * Proses pembelian oleh HRD/GA (pesan, terima barang, invoice) tetap di web.
 */
class PurchaseRequestController extends Controller
{
    public function __construct(private PurchaseService $service) {}

    public function options(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $canSubmit = PurchaseService::canSubmit($user);

        return response()->json([
            'can_submit' => $canSubmit,
            'categories' => array_map(fn (PurchaseCategory $category): array => ['value' => $category->value, 'label' => $category->getLabel()], PurchaseCategory::cases()),
            'repair_tickets' => $canSubmit
                ? RepairTicket::query()
                    ->where('method', RepairMethod::Procurement)
                    ->where('status', RepairTicketStatus::AwaitingProcurement)
                    ->whereDoesntHave('purchases', fn (Builder $query) => $query->whereNotIn('status', [PurchaseStatus::Rejected, PurchaseStatus::Cancelled]))
                    ->latest('id')->limit(50)->get()
                    ->filter(fn (RepairTicket $ticket): bool => $user->can('view', $ticket))
                    ->map(fn (RepairTicket $ticket): array => ['id' => $ticket->id, 'name' => "{$ticket->code} · {$ticket->asset_name}"])->values()
                : [],
            'max_lines' => PurchaseService::MAX_LINES,
            'max_photos' => PurchaseService::MAX_PHOTOS,
        ]);
    }

    /**
     * ?filter=persetujuan: yang menunggu keputusan pengguna ini. ?filter=selesai: milik sendiri yang sudah selesai/ditutup.
     * Selain itu: milik sendiri yang masih berjalan.
     */
    public function index(Request $request): AnonymousResourceCollection
    {
        /** @var User $user */
        $user = $request->user();
        $employeeId = $user->employee?->id ?? 0;
        $filter = $request->string('filter')->toString();
        $closed = [PurchaseStatus::Completed, PurchaseStatus::Rejected, PurchaseStatus::Cancelled];

        $purchases = PurchaseRequest::query()
            ->with(['requester', 'department', 'supervisor', 'finalApprover', 'repairTicket'])
            ->when($filter === 'persetujuan', fn (Builder $query) => $query
                ->where('requester_employee_id', '!=', $employeeId)
                ->where(fn (Builder $query) => $query
                    ->where(fn (Builder $query) => $query->where('status', PurchaseStatus::AwaitingSupervisor)->where('supervisor_employee_id', $employeeId))
                    ->orWhere(fn (Builder $query) => $query->where('status', PurchaseStatus::AwaitingDirector)
                        ->when(
                            $user->employee?->positionLevel() === PositionLevel::PresidentDirector,
                            fn (Builder $query) => $query,
                            fn (Builder $query) => $query->where('final_approver_employee_id', $employeeId),
                        ))))
            ->when($filter !== 'persetujuan', fn (Builder $query) => $query
                ->where('requester_employee_id', $employeeId)
                ->when($filter === 'selesai', fn (Builder $query) => $query->whereIn('status', $closed), fn (Builder $query) => $query->whereNotIn('status', $closed)))
            ->latest('id')
            ->paginate(30);

        return PurchaseRequestResource::collection($purchases);
    }

    public function show(PurchaseRequest $purchaseRequest): PurchaseRequestResource
    {
        Gate::authorize('view', $purchaseRequest);

        return $this->present($purchaseRequest);
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'needed_date' => ['required', 'date'],
            'is_urgent' => ['nullable', 'boolean'],
            'purpose' => ['required', 'string', 'max:1000'],
            'delivery_location' => ['required', 'string', 'max:255'],
            'vendor_suggestion' => ['nullable', 'string', 'max:255'],
            'vendor_url' => ['nullable', 'string', 'max:500'],
            'extra_cost' => ['nullable', 'integer', 'min:0'],
            'repair_ticket_id' => ['nullable', 'integer'],
            'lines' => ['required', 'array', 'min:1', 'max:'.PurchaseService::MAX_LINES],
            'lines.*.name' => ['required', 'string', 'max:255'],
            'lines.*.specification' => ['nullable', 'string', 'max:500'],
            'lines.*.category' => ['required', Rule::enum(PurchaseCategory::class)],
            'lines.*.quantity' => ['required', 'numeric', 'gt:0'],
            'lines.*.unit' => ['required', 'string', 'max:30'],
            'lines.*.unit_price' => ['required', 'integer', 'min:0'],
            'photos' => ['nullable', 'array', 'max:'.PurchaseService::MAX_PHOTOS],
            'photos.*' => ['image', 'max:8192'],
        ]);

        $data['is_urgent'] = $request->boolean('is_urgent');
        $data['lines'] = array_values($data['lines']);
        $purchase = $this->service->submit($data, $request->file('photos', []), $request->user());

        return $this->present($purchase)->response()->setStatusCode(201);
    }

    public function approve(Request $request, PurchaseRequest $purchaseRequest): PurchaseRequestResource
    {
        $request->validate(['note' => ['nullable', 'string', 'max:1000']]);
        $this->service->approve($purchaseRequest, $request->user(), $request->input('note'));

        return $this->present($purchaseRequest);
    }

    public function reject(Request $request, PurchaseRequest $purchaseRequest): PurchaseRequestResource
    {
        $request->validate(['note' => ['required', 'string', 'max:1000']]);
        $this->service->reject($purchaseRequest, $request->user(), $request->string('note')->toString());

        return $this->present($purchaseRequest);
    }

    public function cancel(Request $request, PurchaseRequest $purchaseRequest): PurchaseRequestResource
    {
        $request->validate(['note' => ['required', 'string', 'max:1000']]);
        $this->service->cancel($purchaseRequest, $request->user(), $request->string('note')->toString());

        return $this->present($purchaseRequest);
    }

    private function present(PurchaseRequest $purchase): PurchaseRequestResource
    {
        return new PurchaseRequestResource($purchase->refresh()->load(['requester', 'department', 'supervisor', 'finalApprover', 'repairTicket', 'lines', 'events']));
    }
}
