<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\SecurityHandoverStatus;
use App\Enums\SecurityItemCondition;
use App\Filament\Resources\SecurityHandovers\SecurityHandoverResource;
use App\Http\Controllers\Controller;
use App\Models\SecurityGuard;
use App\Models\SecurityHandover;
use App\Models\SecurityHandoverEntry;
use App\Models\SecuritySchedule;
use App\Models\Shift;
use App\Models\User;
use App\Services\SecurityHandoverService;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Aplikasi HP security: buku jaga (kegiatan per jam, kondisi barang pos), serah terima antar shift, dan jadwal jaga.
 */
class SecurityHandoverController extends Controller
{
    public function __construct(private SecurityHandoverService $service) {}

    /**
     * Buku jaga yang sedang berjalan atau menunggu diterima di lokasi petugas, pilihan untuk membuka buku jaga, dan riwayat.
     */
    public function current(Request $request): JsonResponse
    {
        $guard = $this->guardOf($request);
        $active = $this->service->activeFor($guard->branch_id);
        $now = CarbonImmutable::now();
        $current = $this->service->currentShiftFor($guard, $now);
        $history = SecurityHandover::query()->with(['guards', 'acknowledgedBy'])
            ->where('branch_id', $guard->branch_id)->where('status', SecurityHandoverStatus::Received)
            ->latest('starts_at')->limit(14)->get();

        return response()->json([
            'active' => $active === null ? null : $this->detail($active, $request->user()),
            'is_squad_leader' => SecurityHandoverService::isSquadLeader($request->user()),
            'defaults' => [
                'shift_id' => $current !== null && $current['shift']->is_security ? $current['shift']->id : null,
                'work_date' => ($current['work_date'] ?? $now->startOfDay())->toDateString(),
                'guard_ids' => array_values(array_unique([$guard->id, ...($current === null ? [] : $this->service->scheduledGuardIds($guard->branch_id, $current['shift'], $current['work_date']))])),
            ],
            'shifts' => $this->service->securityShifts()->map(fn (Shift $shift): array => ['value' => $shift->id, 'label' => $shift->name.' ('.substr($shift->start_time, 0, 5).' - '.substr($shift->end_time, 0, 5).')'])->values(),
            'guards' => collect(SecurityHandoverResource::branchGuardOptions($guard->branch_id))->map(fn (string $label, int $id): array => ['value' => $id, 'label' => $label])->values(),
            'conditions' => array_map(fn (SecurityItemCondition $condition): array => ['value' => $condition->value, 'label' => $condition->getLabel()], SecurityItemCondition::cases()),
            'history' => $history->map(fn (SecurityHandover $handover): array => $this->summary($handover))->values(),
        ]);
    }

    public function show(Request $request, SecurityHandover $handover): JsonResponse
    {
        $this->guardOf($request);
        $this->ensureVisible($request, $handover);

        return response()->json(['data' => $this->detail($handover, $request->user())]);
    }

    public function start(Request $request): JsonResponse
    {
        $this->guardOf($request);
        $data = $this->dutyRules($request);

        $handover = $this->service->start($request->user(), Shift::query()->findOrFail($data['shift_id']), CarbonImmutable::parse($data['work_date']), $data['guard_ids'] ?? []);

        return response()->json(['message' => 'Buku jaga dibuka.', 'data' => $this->detail($handover, $request->user())], 201);
    }

    public function addEntry(Request $request, SecurityHandover $handover): JsonResponse
    {
        $this->guardOf($request);
        $this->ensureVisible($request, $handover);
        $data = $request->validate([
            'time' => ['required', 'date_format:H:i'],
            'description' => ['required', 'string', 'max:1000'],
            'note' => ['nullable', 'string', 'max:255'],
        ]);

        $this->service->addEntry($handover, $request->user(), SecurityHandoverResource::timeWithinShift($handover, $data['time']), $data['description'], $data['note'] ?? null);

        return response()->json(['message' => 'Kegiatan dicatat.', 'data' => $this->detail($handover->refresh(), $request->user())]);
    }

    public function deleteEntry(Request $request, SecurityHandover $handover, SecurityHandoverEntry $entry): JsonResponse
    {
        $this->guardOf($request);
        abort_unless($entry->security_handover_id === $handover->id, 404);
        $this->service->deleteEntry($entry, $request->user());

        return response()->json(['message' => 'Kegiatan dihapus.', 'data' => $this->detail($handover->refresh(), $request->user())]);
    }

    public function updateItems(Request $request, SecurityHandover $handover): JsonResponse
    {
        $this->guardOf($request);
        $this->ensureVisible($request, $handover);
        $data = $request->validate([
            'items' => ['present', 'array', 'max:40'],
            'items.*.name' => ['nullable', 'string', 'max:120'],
            'items.*.quantity' => ['nullable', 'string', 'max:30'],
            'items.*.condition' => ['nullable', Rule::enum(SecurityItemCondition::class)],
            'items.*.note' => ['nullable', 'string', 'max:255'],
        ]);

        $this->service->updateItems($handover, $data['items'], $request->user());

        return response()->json(['message' => 'Kondisi barang disimpan.', 'data' => $this->detail($handover->refresh(), $request->user())]);
    }

    public function handOver(Request $request, SecurityHandover $handover): JsonResponse
    {
        $this->guardOf($request);
        $this->ensureVisible($request, $handover);
        $data = $request->validate(['summary' => ['required', 'string', 'max:1000']]);

        $this->service->handOver($handover, $request->user(), $data['summary']);

        return response()->json(['message' => 'Tugas diserahkan. Menunggu diterima petugas shift berikutnya.', 'data' => $this->detail($handover->refresh(), $request->user())]);
    }

    public function receive(Request $request, SecurityHandover $handover): JsonResponse
    {
        $this->guardOf($request);
        $this->ensureVisible($request, $handover);
        $data = $this->dutyRules($request, ['note' => ['nullable', 'string', 'max:1000']]);

        $next = $this->service->receive($handover, $request->user(), Shift::query()->findOrFail($data['shift_id']), CarbonImmutable::parse($data['work_date']), $data['guard_ids'] ?? [], $data['note'] ?? null);

        return response()->json(['message' => 'Tugas diterima. Buku jaga Anda sudah dibuka.', 'data' => $this->detail($next, $request->user())]);
    }

    public function acknowledge(Request $request, SecurityHandover $handover): JsonResponse
    {
        $this->guardOf($request);
        $this->ensureVisible($request, $handover);
        $this->service->acknowledge($handover, $request->user());

        return response()->json(['message' => 'Ditandai mengetahui.', 'data' => $this->detail($handover->refresh(), $request->user())]);
    }

    /**
     * Jadwal jaga 7 hari di lokasi petugas, mulai ?start=YYYY-MM-DD (bawaan: hari ini).
     */
    public function schedule(Request $request): JsonResponse
    {
        $guard = $this->guardOf($request);
        $start = CarbonImmutable::parse($request->date('start')?->toDateString() ?? today()->toDateString())->startOfDay();
        $schedules = SecuritySchedule::query()->with(['securityGuard', 'shift'])
            ->whereHas('securityGuard', fn ($query) => $query->where('is_active', true)->when($guard->branch_id !== null, fn ($query) => $query->where('branch_id', $guard->branch_id)))
            ->whereDate('work_date', '>=', $start->toDateString())
            ->whereDate('work_date', '<=', $start->addDays(6)->toDateString())
            ->get();

        return response()->json([
            'data' => collect(range(0, 6))->map(function (int $offset) use ($start, $schedules, $guard): array {
                $date = $start->addDays($offset);
                $ofDay = $schedules->filter(fn (SecuritySchedule $schedule): bool => $schedule->work_date->isSameDay($date));

                return [
                    'date' => $date->toDateString(),
                    'label' => $date->translatedFormat('l, j M'),
                    'my_shift' => $ofDay->firstWhere('security_guard_id', $guard->id)?->shift?->name,
                    'shifts' => $ofDay->groupBy('shift_id')->map(fn ($group): array => [
                        'name' => $group->first()->shift->name,
                        'time' => substr($group->first()->shift->start_time, 0, 5).' - '.substr($group->first()->shift->end_time, 0, 5),
                        'guards' => $group->map(fn (SecuritySchedule $schedule): string => $schedule->securityGuard->name)->sort()->values(),
                    ])->sortBy('time')->values(),
                ];
            })->values(),
        ]);
    }

    /**
     * @param  array<string, list<mixed>>  $extra
     * @return array<string, mixed>
     */
    private function dutyRules(Request $request, array $extra = []): array
    {
        return $request->validate([
            'shift_id' => ['required', 'integer'],
            'work_date' => ['required', 'date', 'after_or_equal:'.today()->subDay()->toDateString(), 'before_or_equal:'.today()->addDay()->toDateString()],
            'guard_ids' => ['nullable', 'array'],
            'guard_ids.*' => ['integer'],
            ...$extra,
        ]);
    }

    private function guardOf(Request $request): SecurityGuard
    {
        /** @var User $user */
        $user = $request->user();
        $guard = $user->securityGuard;
        abort_if($guard === null || ! $guard->is_active || ! $user->isSecurityGuard(), 403, 'Buku jaga hanya untuk petugas security.');

        return $guard;
    }

    private function ensureVisible(Request $request, SecurityHandover $handover): void
    {
        abort_unless(SecurityHandoverService::visibleTo(SecurityHandover::query()->whereKey($handover->id), $request->user())->exists(), 404);
    }

    /**
     * @return array<string, mixed>
     */
    private function summary(SecurityHandover $handover): array
    {
        return [
            'id' => $handover->id,
            'code' => $handover->code,
            'work_date' => $handover->work_date->toDateString(),
            'shift_name' => $handover->shift_name,
            'time' => $handover->starts_at->format('H:i').' - '.$handover->ends_at->format('H:i'),
            'status' => $handover->status->value,
            'status_label' => $handover->status->getLabel(),
            'guards' => $handover->guards->pluck('name')->values(),
            'item_issues' => $handover->itemIssues(),
            'acknowledged_by' => $handover->acknowledgedBy?->name,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function detail(SecurityHandover $handover, User $user): array
    {
        $handover->loadMissing(['guards', 'entries.recordedBy', 'handedOverBy', 'receivedBy', 'acknowledgedBy']);
        $guardId = $user->securityGuard?->id;
        $onDuty = $handover->guards->contains('id', $guardId);

        return [
            ...$this->summary($handover),
            'items' => array_values($handover->items),
            'entries' => $handover->entries->map(fn (SecurityHandoverEntry $entry): array => [
                'id' => $entry->id,
                'time' => $entry->occurred_at->format('H:i'),
                'occurred_at' => $entry->occurred_at->toIso8601String(),
                'description' => $entry->description,
                'note' => $entry->note,
                'recorded_by' => $entry->recordedBy?->name,
                'can_delete' => $handover->isOpen() && $entry->recorded_by_user_id === $user->id,
            ])->values(),
            'summary' => $handover->summary,
            'handed_over_by' => $handover->handedOverBy?->name,
            'handed_over_at' => $handover->handed_over_at?->toIso8601String(),
            'received_by' => $handover->receivedBy?->name,
            'received_at' => $handover->received_at?->toIso8601String(),
            'receive_note' => $handover->receive_note,
            'acknowledged_at' => $handover->acknowledged_at?->toIso8601String(),
            'can_write' => $handover->isOpen() && $onDuty,
            'can_receive' => $handover->status === SecurityHandoverStatus::HandedOver && ! $onDuty,
            'can_acknowledge' => $handover->status !== SecurityHandoverStatus::Open && $handover->acknowledged_at === null && SecurityHandoverService::isSquadLeader($user),
        ];
    }
}
