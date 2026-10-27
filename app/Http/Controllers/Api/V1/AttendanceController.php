<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\ClockAttendanceRequest;
use App\Http\Resources\AttendanceResource;
use App\Services\GpsAttendanceService;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class AttendanceController extends Controller
{
    /**
     * Riwayat absensi satu bulan (format month=YYYY-MM, default bulan ini).
     */
    public function index(Request $request): AnonymousResourceCollection
    {
        $request->validate(['month' => ['nullable', 'date_format:Y-m']]);
        $month = CarbonImmutable::createFromFormat('Y-m', $request->input('month', now()->format('Y-m')))->startOfMonth();

        $attendances = $request->user()->employee->attendances()
            ->whereDate('work_date', '>=', $month)
            ->whereDate('work_date', '<=', $month->endOfMonth())
            ->orderByDesc('work_date')
            ->get();

        return AttendanceResource::collection($attendances);
    }

    public function clock(ClockAttendanceRequest $request, GpsAttendanceService $service): JsonResponse
    {
        $attendance = $service->clock(
            $request->user()->employee,
            $request->string('direction')->toString(),
            (float) $request->input('latitude'),
            (float) $request->input('longitude'),
            $request->filled('accuracy') ? $request->integer('accuracy') : null,
            $request->boolean('is_mock'),
            (string) $request->header('X-Device-Id'),
        );

        return (new AttendanceResource($attendance))->response()->setStatusCode(200);
    }
}
