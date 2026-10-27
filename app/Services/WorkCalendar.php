<?php

namespace App\Services;

use App\Models\Employee;
use App\Models\Holiday;
use Carbon\CarbonImmutable;
use Carbon\CarbonPeriod;

/**
 * Menentukan hari kerja karyawan dari jadwal shift dan hari libur nasional.
 */
class WorkCalendar
{
    /**
     * @return list<CarbonImmutable>
     */
    public function workDays(Employee $employee, CarbonImmutable $start, CarbonImmutable $end): array
    {
        $holidays = Holiday::query()
            ->whereDate('date', '>=', $start)
            ->whereDate('date', '<=', $end)
            ->where('is_collective_leave', false)
            ->pluck('date')
            ->map(fn ($date): string => $date->toDateString())
            ->all();

        $days = [];

        foreach (CarbonPeriod::create($start, $end) as $date) {
            $day = CarbonImmutable::instance($date);

            if (in_array($day->toDateString(), $holidays, true)) {
                continue;
            }

            if ($employee->shift === null ? $day->isWeekday() : $employee->shift->isWorkDay($day)) {
                $days[] = $day;
            }
        }

        return $days;
    }

    /**
     * Hari kerja normal karyawan pada tanggal ini (bukan akhir pekan shift-nya dan bukan libur nasional).
     */
    public function isWorkDay(Employee $employee, CarbonImmutable $date): bool
    {
        return $this->workDays($employee, $date->startOfDay(), $date->startOfDay()) !== [];
    }

    public function isNationalHoliday(CarbonImmutable $date): bool
    {
        return Holiday::query()->whereDate('date', $date)->where('is_collective_leave', false)->exists();
    }
}
