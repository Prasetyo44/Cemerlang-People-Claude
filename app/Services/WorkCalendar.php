<?php

namespace App\Services;

use App\Models\Employee;
use App\Models\Holiday;
use App\Models\Setting;
use Carbon\CarbonImmutable;
use Carbon\CarbonPeriod;

/**
 * Menentukan hari kerja karyawan dari jadwal shift (menu Jadwal Shift, bila tidak ada ikut shift tetap) dan hari libur nasional.
 * Hari yang ditandai "selalu lembur" (bawaan Sabtu dan Minggu, menu Pengaturan Umum) tidak pernah dihitung hari kerja: masuk di hari itu dihitung lembur lewat SPL.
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

        $roster = app(ShiftRoster::class);
        $roster->preload([$employee->id], $start, $end);
        $days = [];
        $overtimeOnlyWeekdays = array_map('intval', (array) Setting::get('attendance.overtime_only_weekdays'));

        foreach (CarbonPeriod::create($start, $end) as $date) {
            $day = CarbonImmutable::instance($date);

            if (in_array($day->toDateString(), $holidays, true) || in_array($day->dayOfWeek, $overtimeOnlyWeekdays, true)) {
                continue;
            }

            if ($roster->worksOn($employee, $day)) {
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
