<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\IncidentSeverity;
use App\Http\Controllers\Controller;
use App\Models\Employee;
use App\Models\PpeIssuance;
use App\Models\SafetyIncident;
use App\Services\SafetyService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class SafetyController extends Controller
{
    public function __construct(private SafetyService $service) {}

    /**
     * Pilihan formulir laporan K3: tingkat kejadian dan karyawan (rekan satu departemen, atau cari nama/NIK dengan ?q=).
     */
    public function options(Request $request): JsonResponse
    {
        $request->validate(['q' => ['nullable', 'string', 'max:60']], [], ['q' => 'pencarian']);
        $me = $request->user()->employee;
        $search = trim($request->string('q')->toString());

        $employees = Employee::query()->where('is_active', true)->with('department')
            ->when(mb_strlen($search) >= 3,
                fn (Builder $query) => $query->where(fn (Builder $match) => $match->where('name', 'like', '%'.$search.'%')->orWhere('nik', 'like', '%'.$search.'%')),
                fn (Builder $query) => $query->where(fn (Builder $mine) => $mine->where('department_id', $me?->department_id ?? 0)->orWhere('id', $me?->id ?? 0)))
            ->orderBy('name')->limit(50)->get();

        return response()->json([
            'severities' => collect(IncidentSeverity::cases())->map(fn (IncidentSeverity $severity): array => ['value' => $severity->value, 'label' => $severity->getLabel()])->values(),
            'employees' => $employees->map(fn (Employee $employee): array => [
                'id' => $employee->id,
                'name' => $employee->name,
                'nik' => $employee->nik,
                'department' => $employee->department?->name,
                'is_me' => $employee->id === $me?->id,
            ])->values(),
            'max_photos' => SafetyService::MAX_PHOTOS,
        ]);
    }

    /**
     * Laporan K3 yang dibuat atau menimpa karyawan ini (petugas K3 melihat semua).
     */
    public function index(Request $request): JsonResponse
    {
        $incidents = SafetyService::scopeVisibleTo(SafetyIncident::query(), $request->user())
            ->with(['employee', 'attachments'])
            ->latest('occurred_at')
            ->limit(50)
            ->get();

        return response()->json(['data' => $incidents->map(fn (SafetyIncident $incident): array => $this->incident($incident))->values()]);
    }

    public function store(Request $request): JsonResponse
    {
        Gate::authorize('create', SafetyIncident::class);

        $data = $request->validate([
            'severity' => ['required', 'string', 'in:'.implode(',', array_map(fn (IncidentSeverity $severity): string => $severity->value, IncidentSeverity::cases()))],
            'occurred_at' => ['required', 'date'],
            'location' => ['required', 'string', 'max:150'],
            'employee_id' => ['nullable', 'integer', 'exists:employees,id'],
            'description' => ['required', 'string', 'min:10', 'max:3000'],
            'immediate_action' => ['nullable', 'string', 'max:1000'],
            'photos' => ['nullable', 'array', 'max:'.SafetyService::MAX_PHOTOS],
            'photos.*' => ['image', 'max:8192'],
        ], [], [
            'severity' => 'tingkat kejadian',
            'occurred_at' => 'waktu kejadian',
            'location' => 'lokasi',
            'employee_id' => 'korban',
            'description' => 'kronologi',
            'immediate_action' => 'tindakan saat itu',
            'photos' => 'foto',
        ]);

        $incident = $this->service->report($data, $request->file('photos', []), $request->user());

        return response()->json(['message' => 'Laporan '.$incident->code.' terkirim. Terima kasih sudah melapor.', 'data' => $this->incident($incident->load(['employee', 'attachments']))], 201);
    }

    /**
     * APD yang dipegang karyawan ini dan kapan diganti.
     */
    public function myPpe(Request $request): JsonResponse
    {
        $items = PpeIssuance::query()
            ->where('employee_id', $request->user()->employee?->id ?? 0)
            ->whereNull('replaced_at')
            ->orderBy('item')
            ->get();

        return response()->json(['data' => $items->map(fn (PpeIssuance $item): array => [
            'id' => $item->id,
            'item' => $item->item,
            'size' => $item->size,
            'quantity' => $item->quantity,
            'issued_on' => $item->issued_on->toDateString(),
            'replace_on' => $item->replace_on?->toDateString(),
            'is_due' => $item->isDue(),
        ])->values()]);
    }

    /**
     * @return array<string, mixed>
     */
    private function incident(SafetyIncident $incident): array
    {
        return [
            'id' => $incident->id,
            'code' => $incident->code,
            'occurred_at' => $incident->occurred_at->toIso8601String(),
            'occurred_label' => $incident->occurred_at->translatedFormat('j M Y, H:i'),
            'location' => $incident->location,
            'severity' => $incident->severity->value,
            'severity_label' => $incident->severity->shortLabel(),
            'employee' => $incident->employee?->name,
            'description' => $incident->description,
            'corrective_action' => $incident->corrective_action,
            'status' => $incident->status->value,
            'status_label' => $incident->status->getLabel(),
            'photo_count' => $incident->attachments->count(),
        ];
    }
}
