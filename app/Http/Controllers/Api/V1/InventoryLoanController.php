<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\InventoryCondition;
use App\Enums\LoanStatus;
use App\Enums\PositionLevel;
use App\Http\Controllers\Controller;
use App\Http\Resources\InventoryLoanResource;
use App\Models\Employee;
use App\Models\InventoryItem;
use App\Models\InventoryLoan;
use App\Models\User;
use App\Policies\InventoryItemPolicy;
use App\Services\InventoryLoanService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

/**
 * Peminjaman inventaris dari HP: Kepala/HRD mengajukan, pejabat menyetujui, petugas menyerahkan dengan foto,
 * peminjam mengonfirmasi penerimaan, lalu petugas mencatat pengembalian.
 */
class InventoryLoanController extends Controller
{
    public function __construct(private InventoryLoanService $service) {}

    public function options(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $canCreate = InventoryItemPolicy::managesDepartment($user, null);
        $person = fn (Employee $employee): array => ['id' => $employee->id, 'name' => $employee->name.($employee->department ? ' · '.$employee->department->name : '')];

        return response()->json([
            'can_create' => $canCreate,
            'items' => $canCreate
                ? InventoryItem::query()->with('department')
                    ->when(! $user->isHrd(), fn (Builder $query) => $query->where('department_id', $user->employee?->department_id ?? 0))
                    ->orderBy('name')->get()
                    ->filter(fn (InventoryItem $item): bool => $item->isLendable() && $item->availableQuantity() > 0)
                    ->map(fn (InventoryItem $item): array => [
                        'id' => $item->id,
                        'name' => "{$item->name} ({$item->code}) · tersedia {$item->availableQuantity()} {$item->unit}",
                        'department_id' => $item->department_id,
                    ])->values()
                : [],
            'employees' => $canCreate ? Employee::query()->with('department')->where('is_active', true)->orderBy('name')->get()->map($person)->values() : [],
            'handover_staff' => $canCreate ? Employee::query()->with('department')->where('is_active', true)->whereNotNull('user_id')->orderBy('name')->get()
                ->map(fn (Employee $employee): array => [...$person($employee), 'department_id' => $employee->department_id])->values() : [],
            'approvers' => $canCreate ? Employee::query()->with(['department', 'position'])->where('is_active', true)->orderBy('name')->get()
                ->filter(fn (Employee $employee): bool => $employee->positionLevel()->value >= PositionLevel::Manager->value)
                ->map($person)->values() : [],
            'conditions' => array_map(fn (InventoryCondition $condition): array => ['value' => $condition->value, 'label' => $condition->getLabel()], InventoryCondition::cases()),
            'max_photos' => InventoryLoanService::MAX_PHOTOS,
        ]);
    }

    /**
     * Peminjaman yang melibatkan pengguna ini (peminjam, penyerah, pejabat, atau pembuat). HRD melihat semua.
     */
    public function index(Request $request): AnonymousResourceCollection
    {
        /** @var User $user */
        $user = $request->user();
        $employeeId = $user->employee?->id ?? 0;
        $open = $request->string('filter')->toString() !== 'selesai';

        $loans = InventoryLoan::query()
            ->with(['item.department', 'borrower', 'handover', 'approver'])
            ->when(! $user->isHrd(), fn (Builder $query) => $query->where(fn (Builder $query) => $query
                ->where('borrower_employee_id', $employeeId)
                ->orWhere('handover_employee_id', $employeeId)
                ->orWhere('approver_employee_id', $employeeId)
                ->orWhere('created_by_user_id', $user->id)
                ->when(($user->employee?->positionLevel()->value ?? 0) >= PositionLevel::GeneralManager->value, fn (Builder $query) => $query->orWhere('status', LoanStatus::Pending))))
            ->whereIn('status', $open ? LoanStatus::open() : [LoanStatus::Returned, LoanStatus::Rejected, LoanStatus::Cancelled])
            ->latest('id')
            ->paginate(30);

        return InventoryLoanResource::collection($loans);
    }

    public function show(InventoryLoan $inventoryLoan): InventoryLoanResource
    {
        Gate::authorize('view', $inventoryLoan);

        return $this->present($inventoryLoan);
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'inventory_item_id' => ['required', 'integer'],
            'quantity' => ['required', 'integer', 'min:1'],
            'borrower_employee_id' => ['required', 'integer'],
            'handover_employee_id' => ['required', 'integer'],
            'approver_employee_id' => ['required', 'integer'],
            'start_date' => ['required', 'date'],
            'due_date' => ['required', 'date'],
            'purpose' => ['required', 'string', 'max:500'],
            'location' => ['required', 'string', 'max:255'],
            'accessories' => ['nullable', 'string', 'max:500'],
        ]);

        $loan = $this->service->create($data, $request->user());

        return $this->present($loan)->response()->setStatusCode(201);
    }

    public function approve(Request $request, InventoryLoan $inventoryLoan): InventoryLoanResource
    {
        $request->validate(['note' => ['nullable', 'string', 'max:1000']]);
        $this->service->approve($inventoryLoan, $request->user(), $request->input('note'));

        return $this->present($inventoryLoan);
    }

    public function reject(Request $request, InventoryLoan $inventoryLoan): InventoryLoanResource
    {
        $request->validate(['note' => ['required', 'string', 'min:5', 'max:1000']]);
        $this->service->reject($inventoryLoan, $request->user(), $request->string('note')->toString());

        return $this->present($inventoryLoan);
    }

    public function cancel(Request $request, InventoryLoan $inventoryLoan): InventoryLoanResource
    {
        $request->validate(['note' => ['required', 'string', 'min:5', 'max:1000']]);
        $this->service->cancel($inventoryLoan, $request->user(), $request->string('note')->toString());

        return $this->present($inventoryLoan);
    }

    public function handOver(Request $request, InventoryLoan $inventoryLoan): InventoryLoanResource
    {
        $request->validate(['note' => ['required', 'string', 'max:1000'], ...$this->photoRules()]);
        $this->service->handOver($inventoryLoan, $request->user(), $request->string('note')->toString(), $request->file('photos', []));

        return $this->present($inventoryLoan);
    }

    public function confirmReceipt(Request $request, InventoryLoan $inventoryLoan): InventoryLoanResource
    {
        $this->service->confirmReceipt($inventoryLoan, $request->user());

        return $this->present($inventoryLoan);
    }

    public function physicalReceipt(Request $request, InventoryLoan $inventoryLoan): InventoryLoanResource
    {
        $request->validate(['note' => ['required', 'string', 'max:1000'], ...$this->photoRules()]);
        $this->service->recordPhysicalReceipt($inventoryLoan, $request->user(), $request->string('note')->toString(), $request->file('photos', []));

        return $this->present($inventoryLoan);
    }

    public function receiveReturn(Request $request, InventoryLoan $inventoryLoan): InventoryLoanResource
    {
        $data = $request->validate([
            'condition' => ['required', Rule::enum(InventoryCondition::class)],
            'note' => ['required', 'string', 'max:1000'],
            ...$this->photoRules(),
        ]);

        $this->service->receiveReturn($inventoryLoan, $request->user(), InventoryCondition::from($data['condition']), $data['note'], $request->file('photos', []));

        return $this->present($inventoryLoan);
    }

    /**
     * @return array<string, list<string>>
     */
    private function photoRules(): array
    {
        return [
            'photos' => ['nullable', 'array', 'max:'.InventoryLoanService::MAX_PHOTOS],
            'photos.*' => ['image', 'max:8192'],
        ];
    }

    private function present(InventoryLoan $loan): InventoryLoanResource
    {
        return new InventoryLoanResource($loan->refresh()->load(['item.department', 'borrower', 'handover', 'approver']));
    }
}
