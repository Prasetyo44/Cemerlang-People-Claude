<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\StoreReimbursementRequest;
use App\Http\Resources\ReimbursementResource;
use App\Models\Reimbursement;
use App\Services\ReimbursementService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class ReimbursementController extends Controller
{
    public function __construct(private ReimbursementService $service) {}

    public function index(Request $request): AnonymousResourceCollection
    {
        $reimbursements = Reimbursement::query()
            ->where('employee_id', $request->user()->employee->id)
            ->with(['items', 'approvalSteps.approver', 'approvalSteps.actedBy'])
            ->latest()
            ->paginate(20);

        return ReimbursementResource::collection($reimbursements)
            ->additional(['limit' => ReimbursementService::limitSummary($request->user()->employee)]);
    }

    public function store(StoreReimbursementRequest $request): JsonResponse
    {
        $items = collect($request->validated('items'))->values()->map(fn (array $item, int $index): array => [
            'expense_date' => $item['expense_date'],
            'description' => $item['description'],
            'amount' => (int) $item['amount'],
            'receipts' => $request->file("items.{$index}.receipts", []),
        ])->all();

        $created = $this->service->submit($request->user()->employee, $request->user(), $request->string('purpose')->toString(), $items);

        return (new ReimbursementResource($created->load(['items', 'approvalSteps'])))->response()->setStatusCode(201);
    }

    public function cancel(Request $request, Reimbursement $reimbursement): ReimbursementResource
    {
        $request->validate(['note' => ['required', 'string', 'max:2000']]);

        return new ReimbursementResource($this->service->cancel($reimbursement, $request->user(), $request->string('note')->toString()));
    }
}
