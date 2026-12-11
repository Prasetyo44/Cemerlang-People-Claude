<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Services\ShiftRoster;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ShiftScheduleController extends Controller
{
    public function __construct(private ShiftRoster $roster) {}

    /**
     * Jadwal shift karyawan ini untuk 14 hari mulai hari ini (atau tanggal "from").
     */
    public function mine(Request $request): JsonResponse
    {
        $request->validate(['from' => ['nullable', 'date_format:Y-m-d']], [], ['from' => 'tanggal mulai']);
        $employee = $request->user()->employee;
        $start = $request->filled('from') ? CarbonImmutable::parse($request->string('from')->toString()) : CarbonImmutable::today();
        $end = $start->addDays(13);
        $this->roster->preload([$employee->id], $start, $end);
        $days = [];

        for ($day = $start; $day->lessThanOrEqualTo($end); $day = $day->addDay()) {
            $schedule = $this->roster->scheduleOn($employee, $day);
            $works = $this->roster->worksOn($employee, $day);
            $shift = $works ? $this->roster->shiftOn($employee, $day) : null;

            $days[] = [
                'date' => $day->toDateString(),
                'day_label' => $day->translatedFormat('l, j M'),
                'is_day_off' => ! $works,
                'is_scheduled' => $schedule !== null,
                'shift' => $shift?->name,
                'start_time' => $shift ? substr($shift->start_time, 0, 5) : null,
                'end_time' => $shift ? substr($shift->end_time, 0, 5) : null,
            ];
        }

        return response()->json(['data' => $days]);
    }
}
