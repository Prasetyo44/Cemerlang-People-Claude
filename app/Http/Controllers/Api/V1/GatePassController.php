<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\GatePassKind;
use App\Enums\GateVehicleType;
use App\Http\Controllers\Controller;
use App\Http\Resources\GatePassResource;
use App\Models\Employee;
use App\Models\EmployeeRequest;
use App\Models\GatePass;
use App\Services\GatePassService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

/**
 * Aplikasi HP security: catat orang/kendaraan keluar beserta foto, lihat siapa yang masih di luar, catat saat kembali.
 */
class GatePassController extends Controller
{
    public function __construct(private GatePassService $service) {}

    public function options(Request $request): JsonResponse
    {
        Gate::authorize('create', GatePass::class);

        return response()->json([
            'kinds' => array_map(fn (GatePassKind $kind): array => ['value' => $kind->value, 'label' => $kind->getLabel(), 'needs_employee' => $kind->requestKind() !== null], GatePassKind::cases()),
            'vehicle_types' => array_map(fn (GateVehicleType $type): array => ['value' => $type->value, 'label' => $type->getLabel(), 'needs_cabin_photo' => $type->needsCabinPhoto()], GateVehicleType::cases()),
            'photo_slots' => collect(GatePassService::PHOTO_SLOTS)->map(fn (string $label, string $value): array => ['value' => $value, 'label' => $label])->values(),
            'employees' => Employee::query()->with('department')->where('is_active', true)->orderBy('name')->get()
                ->map(fn (Employee $employee): array => ['id' => $employee->id, 'name' => $employee->name, 'nik' => $employee->nik, 'department' => $employee->department?->name])->values(),
        ]);
    }

    /**
     * Izin keluar dan dinas luar yang disetujui hari ini.
     */
    public function permits(): JsonResponse
    {
        Gate::authorize('create', GatePass::class);

        return response()->json([
            'data' => $this->service->permitsOn(today()->toImmutable())->map(fn (EmployeeRequest $permit): array => [
                'code' => $permit->code,
                'employee_id' => $permit->employee_id,
                'employee' => $permit->employee?->name,
                'department' => $permit->employee?->department?->name,
                'kind' => $permit->kind->value === 'izin' ? GatePassKind::Permission->value : GatePassKind::FieldDuty->value,
                'kind_label' => $permit->kind->getLabel(),
                'reason' => $permit->reason,
                'is_outside' => GatePass::query()->outside()->where('employee_id', $permit->employee_id)->exists(),
            ])->values(),
        ]);
    }

    /**
     * ?filter=luar (default: masih di luar) atau ?filter=hari_ini (semua catatan hari ini).
     */
    public function index(Request $request): AnonymousResourceCollection
    {
        Gate::authorize('viewAny', GatePass::class);

        $passes = GatePass::query()
            ->with(['employee.department', 'employeeRequest', 'outBy', 'inBy'])
            ->when($request->string('filter')->toString() === 'hari_ini',
                fn ($query) => $query->where(fn ($query) => $query->whereDate('out_at', today())->orWhereDate('in_at', today())),
                fn ($query) => $query->outside())
            ->latest('out_at')
            ->limit(100)
            ->get();

        return GatePassResource::collection($passes);
    }

    public function checkOut(Request $request): JsonResponse
    {
        Gate::authorize('create', GatePass::class);

        $data = $request->validate([
            'kind' => ['required', Rule::enum(GatePassKind::class)],
            'employee_id' => ['nullable', 'integer'],
            'person_name' => ['nullable', 'string', 'max:120'],
            'vehicle_type' => ['required', Rule::enum(GateVehicleType::class)],
            'is_company_vehicle' => ['nullable', 'boolean'],
            'vehicle_plate' => ['nullable', 'string', 'max:20'],
            'driver_name' => ['nullable', 'string', 'max:120'],
            'delivery_note_number' => ['nullable', 'string', 'max:60'],
            'destination' => ['required', 'string', 'max:150'],
            'purpose' => ['required', 'string', 'max:1000'],
            'goods' => ['nullable', 'string', 'max:1000'],
            'note' => ['nullable', 'string', 'max:1000'],
            ...$this->photoRules(),
        ]);

        $pass = $this->service->checkOut($data, $this->photos($request), $request->user());

        return (new GatePassResource($pass->load(['employee.department', 'employeeRequest', 'outBy'])))->response()->setStatusCode(201);
    }

    public function checkIn(Request $request, GatePass $gatePass): GatePassResource
    {
        Gate::authorize('create', GatePass::class);
        $request->validate(['note' => ['nullable', 'string', 'max:1000'], ...$this->photoRules()]);

        $this->service->checkIn($gatePass, $request->user(), $request->input('note'), $this->photos($request));

        return new GatePassResource($gatePass->refresh()->load(['employee.department', 'employeeRequest', 'outBy', 'inBy']));
    }

    /**
     * @return array<string, list<string>>
     */
    private function photoRules(): array
    {
        return [
            'photos' => ['nullable', 'array'],
            'photos.*' => ['image', 'max:8192'],
        ];
    }

    /**
     * @return array<string, UploadedFile>
     */
    private function photos(Request $request): array
    {
        return array_intersect_key((array) $request->file('photos', []), GatePassService::PHOTO_SLOTS);
    }
}
