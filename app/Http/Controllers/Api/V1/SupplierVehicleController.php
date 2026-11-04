<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\GateVehicleType;
use App\Http\Controllers\Controller;
use App\Models\SupplierVehicleCheck;
use App\Services\SupplierVehicleService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

/**
 * Aplikasi HP security: catat kendaraan supplier yang datang dan saat keluar.
 */
class SupplierVehicleController extends Controller
{
    public function __construct(private SupplierVehicleService $service) {}

    public function options(): JsonResponse
    {
        Gate::authorize('create', SupplierVehicleCheck::class);

        return response()->json([
            'vehicle_types' => array_map(fn (GateVehicleType $type): array => ['value' => $type->value, 'label' => $type->getLabel()], SupplierVehicleService::vehicleTypes()),
            'suppliers' => $this->service->knownSuppliers()->values(),
            'max_photos' => SupplierVehicleService::MAX_PHOTOS,
        ]);
    }

    /**
     * ?filter=dalam (bawaan: masih di dalam) atau ?filter=hari_ini (semua yang datang atau keluar hari ini).
     */
    public function index(Request $request): JsonResponse
    {
        Gate::authorize('viewAny', SupplierVehicleCheck::class);

        $checks = SupplierVehicleCheck::query()
            ->with(['arrivedBy', 'leftBy'])
            ->when($request->string('filter')->toString() === 'hari_ini',
                fn ($query) => $query->where(fn ($query) => $query->whereDate('arrived_at', today())->orWhereDate('left_at', today())),
                fn ($query) => $query->inside())
            ->latest('arrived_at')
            ->limit(100)
            ->get();

        return response()->json(['data' => $checks->map(fn (SupplierVehicleCheck $check): array => $this->row($check))->values()]);
    }

    public function store(Request $request): JsonResponse
    {
        Gate::authorize('create', SupplierVehicleCheck::class);

        $data = $request->validate([
            'vehicle_plate' => ['required', 'string', 'max:20'],
            'vehicle_type' => ['required', Rule::enum(GateVehicleType::class)],
            'driver_name' => ['required', 'string', 'max:120'],
            'supplier_name' => ['required', 'string', 'max:150'],
            'goods' => ['required', 'string', 'max:2000'],
            'delivery_note_number' => ['nullable', 'string', 'max:60'],
            'note' => ['nullable', 'string', 'max:1000'],
            'photos' => ['nullable', 'array', 'max:'.SupplierVehicleService::MAX_PHOTOS],
            'photos.*' => ['image', 'max:8192'],
        ]);

        $check = $this->service->arrive($data, array_values($request->file('photos', [])), $request->user());

        return response()->json(['message' => "{$check->vehicle_plate} dicatat masuk.", 'data' => $this->row($check->load('arrivedBy'))], 201);
    }

    public function depart(Request $request, SupplierVehicleCheck $check): JsonResponse
    {
        Gate::authorize('create', SupplierVehicleCheck::class);
        $request->validate(['note' => ['nullable', 'string', 'max:1000']]);

        $this->service->depart($check, $request->user(), $request->input('note'));

        return response()->json(['message' => "{$check->vehicle_plate} dicatat keluar.", 'data' => $this->row($check->refresh()->load(['arrivedBy', 'leftBy']))]);
    }

    /**
     * @return array<string, mixed>
     */
    private function row(SupplierVehicleCheck $check): array
    {
        return [
            'id' => $check->id,
            'code' => $check->code,
            'vehicle_plate' => $check->vehicle_plate,
            'vehicle_type' => $check->vehicle_type->value,
            'vehicle_label' => $check->vehicle_type->getLabel(),
            'driver_name' => $check->driver_name,
            'supplier_name' => $check->supplier_name,
            'goods' => $check->goods,
            'delivery_note_number' => $check->delivery_note_number,
            'arrived_at' => $check->arrived_at->toIso8601String(),
            'arrived_by' => $check->arrivedBy?->name,
            'left_at' => $check->left_at?->toIso8601String(),
            'left_by' => $check->leftBy?->name,
            'duration' => $check->durationLabel(),
            'is_inside' => $check->isInside(),
        ];
    }
}
