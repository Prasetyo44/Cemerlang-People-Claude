<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\SecurityAttendance;
use App\Models\SecurityGuard;
use App\Models\Setting;
use App\Models\User;
use App\Services\SecurityAttendanceService;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Absen jaga petugas security dari HP: absen masuk dan pulang dengan GPS di lokasi jaga, serta riwayat jaga terakhir.
 */
class SecurityShiftController extends Controller
{
    public function __construct(private SecurityAttendanceService $service) {}

    public function show(Request $request): JsonResponse
    {
        $guard = $this->guardOf($request);
        $open = $this->service->openShift($guard, CarbonImmutable::now());

        return response()->json([
            'guard' => ['name' => $guard->name, 'code' => $guard->guard_code, 'branch' => $guard->branch?->name, 'shift' => $guard->shift?->name],
            'open_shift' => $open === null ? null : $this->row($open),
            'history' => $guard->attendances()->latest('check_in_at')->limit(14)->get()->map(fn (SecurityAttendance $attendance): array => $this->row($attendance))->values(),
            'max_accuracy_meters' => (int) Setting::get('security.max_accuracy_m'),
        ]);
    }

    public function clock(Request $request): JsonResponse
    {
        $data = $request->validate([
            'direction' => ['required', Rule::in(['in', 'out'])],
            'latitude' => ['required', 'numeric', 'between:-90,90'],
            'longitude' => ['required', 'numeric', 'between:-180,180'],
            'accuracy' => ['nullable', 'numeric', 'min:0'],
        ]);

        $attendance = $this->service->clockByGps(
            $this->guardOf($request),
            $data['direction'],
            (float) $data['latitude'],
            (float) $data['longitude'],
            isset($data['accuracy']) ? (int) round((float) $data['accuracy']) : null,
        );

        return response()->json([
            'message' => $data['direction'] === 'in'
                ? 'Absen masuk tercatat '.$attendance->check_in_at->format('H:i').($attendance->late_minutes > 0 ? ", terlambat {$attendance->late_minutes} menit." : '.')
                : 'Absen pulang tercatat '.$attendance->check_out_at->format('H:i').'.',
            'data' => $this->row($attendance->refresh()),
        ]);
    }

    private function guardOf(Request $request): SecurityGuard
    {
        /** @var User $user */
        $user = $request->user();
        $guard = $user->securityGuard;
        abort_if($guard === null || ! $user->isSecurityGuard(), 403, 'Absen jaga hanya untuk petugas security.');

        return $guard;
    }

    /**
     * @return array{id: int, work_date: string, check_in_at: ?string, check_out_at: ?string, late_minutes: int}
     */
    private function row(SecurityAttendance $attendance): array
    {
        return [
            'id' => $attendance->id,
            'work_date' => $attendance->work_date->toDateString(),
            'check_in_at' => $attendance->check_in_at?->toIso8601String(),
            'check_out_at' => $attendance->check_out_at?->toIso8601String(),
            'late_minutes' => (int) $attendance->late_minutes,
        ];
    }
}
