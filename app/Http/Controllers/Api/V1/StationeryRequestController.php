<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\StationeryItem;
use App\Models\StationeryRequest;
use App\Models\StationeryRequestLine;
use App\Models\User;
use App\Services\StationeryService;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

/**
 * Bon ATK dari HP: pilih barang dari katalog cabang, ajukan, pantau sampai diserahkan pada hari layanan.
 */
class StationeryRequestController extends Controller
{
    public function __construct(private StationeryService $service) {}

    public function options(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $branchId = $user->employee?->branch_id;

        return response()->json([
            'items' => StationeryItem::query()->where('is_active', true)->where('branch_id', $branchId)->orderBy('name')->get()
                ->map(fn (StationeryItem $item): array => [
                    'id' => $item->id,
                    'name' => $item->name,
                    'specification' => $item->specification,
                    'unit' => $item->unit,
                    'stock' => $item->stock,
                ])->values(),
            'service_day' => StationeryService::serviceDayName(),
            'next_service_date' => $this->service->nextServiceDate(CarbonImmutable::today())->toDateString(),
            'max_lines' => StationeryService::MAX_LINES,
        ]);
    }

    public function index(Request $request): JsonResponse
    {
        $requests = StationeryRequest::query()
            ->with('lines.item')
            ->where('employee_id', $request->user()->employee?->id ?? 0)
            ->latest('id')
            ->limit(50)
            ->get();

        return response()->json(['data' => $requests->map(fn (StationeryRequest $stationeryRequest): array => $this->row($stationeryRequest, $request->user()))->values()]);
    }

    public function store(Request $request): JsonResponse
    {
        Gate::authorize('create', StationeryRequest::class);

        $data = $request->validate([
            'purpose' => ['required', 'string', 'max:500'],
            'lines' => ['required', 'array', 'min:1', 'max:'.StationeryService::MAX_LINES],
            'lines.*.stationery_item_id' => ['required', 'integer'],
            'lines.*.quantity' => ['required', 'integer', 'min:1'],
        ]);

        /** @var User $user */
        $user = $request->user();
        $stationeryRequest = $this->service->submit($user->employee, $data['purpose'], array_values($data['lines']), $user);

        return response()->json(['data' => $this->row($stationeryRequest->load('lines.item'), $user)], 201);
    }

    public function cancel(Request $request, StationeryRequest $stationeryRequest): JsonResponse
    {
        Gate::authorize('view', $stationeryRequest);
        $this->service->cancel($stationeryRequest, $request->user());

        return response()->json(['data' => $this->row($stationeryRequest->refresh()->load('lines.item'), $request->user())]);
    }

    /**
     * @return array<string, mixed>
     */
    private function row(StationeryRequest $stationeryRequest, User $user): array
    {
        return [
            'id' => $stationeryRequest->id,
            'code' => $stationeryRequest->code,
            'purpose' => $stationeryRequest->purpose,
            'status' => $stationeryRequest->status->value,
            'status_label' => $stationeryRequest->status->getLabel(),
            'service_date' => $stationeryRequest->service_date->toDateString(),
            'note' => $stationeryRequest->note,
            'receiver_name' => $stationeryRequest->receiver_name,
            'issued_at' => $stationeryRequest->issued_at?->toIso8601String(),
            'created_at' => $stationeryRequest->created_at->toIso8601String(),
            'lines' => $stationeryRequest->lines->map(fn (StationeryRequestLine $line): array => [
                'name' => $line->item?->name,
                'unit' => $line->item?->unit,
                'quantity' => $line->quantity,
                'issued_quantity' => $line->issued_quantity,
            ])->values(),
            'can' => ['cancel' => $this->service->canCancel($stationeryRequest, $user)],
        ];
    }
}
