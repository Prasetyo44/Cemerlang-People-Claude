<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\EmployeeLoanStatus;
use App\Http\Controllers\Controller;
use App\Http\Resources\EmployeeLoanResource;
use App\Models\EmployeeLoan;
use App\Models\User;
use App\Services\EmployeeLoanService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\Gate;

/**
 * Kasbon dari HP: karyawan mengajukan dan memantau cicilannya; Direksi menyetujui atau menolak.
 */
class EmployeeLoanController extends Controller
{
    public function __construct(private EmployeeLoanService $service) {}

    public function options(Request $request): JsonResponse
    {
        return response()->json([
            'min_amount' => EmployeeLoanService::MIN_AMOUNT,
            'max_amount' => EmployeeLoanService::MAX_AMOUNT,
            'max_installments' => EmployeeLoanService::MAX_INSTALLMENTS,
            'is_director' => $request->user()->hasRole(User::ROLE_DIRECTOR),
        ]);
    }

    /**
     * ?filter=persetujuan untuk Direksi: kasbon karyawan lain yang menunggu keputusan. Selain itu: kasbon milik sendiri.
     */
    public function index(Request $request): AnonymousResourceCollection
    {
        /** @var User $user */
        $user = $request->user();

        $loans = EmployeeLoan::query()
            ->with(['employee.department', 'decidedBy'])
            ->when(
                $request->string('filter')->toString() === 'persetujuan',
                fn ($query) => $query->where('status', EmployeeLoanStatus::Pending)
                    ->where('employee_id', '!=', $user->employee?->id ?? 0)
                    ->when(! $user->hasRole(User::ROLE_DIRECTOR), fn ($query) => $query->whereRaw('1 = 0')),
                fn ($query) => $query->where('employee_id', $user->employee?->id ?? 0),
            )
            ->latest('id')
            ->paginate(30);

        return EmployeeLoanResource::collection($loans);
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'amount' => ['required', 'integer', 'min:1'],
            'installments' => ['required', 'integer', 'min:1'],
            'reason' => ['required', 'string', 'max:1000'],
        ]);

        /** @var User $user */
        $user = $request->user();
        $loan = $this->service->submit($user->employee, (int) $data['amount'], (int) $data['installments'], $data['reason'], $user);

        return $this->present($loan)->response()->setStatusCode(201);
    }

    public function approve(Request $request, EmployeeLoan $employeeLoan): EmployeeLoanResource
    {
        Gate::authorize('view', $employeeLoan);
        $request->validate(['note' => ['nullable', 'string', 'max:1000']]);

        return $this->present($this->service->approve($employeeLoan, $request->user(), $request->input('note')));
    }

    public function reject(Request $request, EmployeeLoan $employeeLoan): EmployeeLoanResource
    {
        Gate::authorize('view', $employeeLoan);
        $request->validate(['note' => ['required', 'string', 'max:1000']]);

        return $this->present($this->service->reject($employeeLoan, $request->user(), $request->string('note')->toString()));
    }

    public function cancel(Request $request, EmployeeLoan $employeeLoan): EmployeeLoanResource
    {
        Gate::authorize('view', $employeeLoan);

        return $this->present($this->service->cancel($employeeLoan, $request->user()));
    }

    private function present(EmployeeLoan $loan): EmployeeLoanResource
    {
        return new EmployeeLoanResource($loan->refresh()->load(['employee.department', 'decidedBy']));
    }
}
