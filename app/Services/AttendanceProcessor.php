<?php

namespace App\Services;

use App\Enums\AttendanceSource;
use App\Enums\AttendanceStatus;
use App\Models\Attendance;
use App\Models\AttendanceLog;
use App\Models\Employee;
use App\Models\Holiday;
use App\Models\Setting;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * Mengubah scan mentah (mesin atau GPS) menjadi satu baris absensi per karyawan per tanggal kerja.
 *
 * Scan mesin dibagi dua jendela: dari 4 jam sebelum shift sampai pertengahan shift dihitung masuk,
 * setelah pertengahan sampai 8 jam sesudah shift dihitung pulang. Scan GPS sudah membawa tanda masuk/pulang.
 */
class AttendanceProcessor
{
    public const GPS_IN = 'in';

    public const GPS_OUT = 'out';

    private const EARLY_WINDOW_HOURS = 4;

    private const LATE_WINDOW_HOURS = 8;

    /**
     * Tanggal kerja untuk sebuah waktu scan. Shift malam yang lewat tengah malam tetap milik tanggal mulainya.
     */
    public function workDateFor(Employee $employee, CarbonImmutable $at): CarbonImmutable
    {
        $today = $at->startOfDay();
        $shift = $employee->shift;

        if ($shift === null) {
            return $today;
        }

        $yesterday = $today->subDay();
        $yesterdayShiftCrossesMidnight = $shift->endsAt($yesterday)->isAfter($today);

        if ($yesterdayShiftCrossesMidnight && $at->isBefore($shift->startsAt($today)->subHours(self::EARLY_WINDOW_HOURS))) {
            return $yesterday;
        }

        return $today;
    }

    public function process(Employee $employee, CarbonImmutable $workDate): ?Attendance
    {
        $workDate = $workDate->startOfDay();
        $existing = Attendance::query()->where('employee_id', $employee->id)->whereDate('work_date', $workDate)->first();

        if ($existing !== null && ($existing->is_locked || $existing->employee_request_id !== null)) {
            return $existing;
        }

        if (app(PeriodLockService::class)->isClosed($workDate)) {
            return $existing;
        }

        [$windowStart, $windowEnd, $middle] = $this->windows($employee, $workDate);

        /** @var Collection<int, AttendanceLog> $logs */
        $logs = AttendanceLog::query()
            ->where('employee_id', $employee->id)
            ->whereBetween('scanned_at', [$windowStart, $windowEnd])
            ->orderBy('scanned_at')
            ->get();

        [$checkIn, $checkOut] = $this->pickScans($logs, $middle);
        $isWorkDay = $this->isWorkDay($employee, $workDate);

        if ($checkIn === null && $checkOut === null) {
            if (! $isWorkDay || $workDate->isToday() || $workDate->isFuture()) {
                return $existing;
            }

            return $this->save($existing, $employee, $workDate, [
                'status' => AttendanceStatus::Absent,
                'late_minutes' => 0,
            ]);
        }

        $lateMinutes = $isWorkDay ? $this->lateMinutes($employee, $workDate, $checkIn) : 0;

        return $this->save($existing, $employee, $workDate, [
            'check_in_at' => $checkIn?->scanned_at,
            'check_in_source' => $checkIn?->source,
            'check_in_latitude' => $checkIn?->latitude,
            'check_in_longitude' => $checkIn?->longitude,
            'check_out_at' => $checkOut?->scanned_at,
            'check_out_source' => $checkOut?->source,
            'check_out_latitude' => $checkOut?->latitude,
            'check_out_longitude' => $checkOut?->longitude,
            'status' => $lateMinutes > 0 ? AttendanceStatus::Late : AttendanceStatus::Present,
            'late_minutes' => $lateMinutes,
        ]);
    }

    /**
     * @return array{0: CarbonImmutable, 1: CarbonImmutable, 2: CarbonImmutable}
     */
    private function windows(Employee $employee, CarbonImmutable $workDate): array
    {
        $shift = $employee->shift;

        if ($shift === null) {
            return [$workDate, $workDate->endOfDay(), $workDate->setTime(12, 0)];
        }

        $start = $shift->startsAt($workDate);
        $end = $shift->endsAt($workDate);

        return [
            $start->subHours(self::EARLY_WINDOW_HOURS),
            $end->addHours(self::LATE_WINDOW_HOURS),
            $start->addSeconds((int) ($start->diffInSeconds($end) / 2)),
        ];
    }

    /**
     * @param  Collection<int, AttendanceLog>  $logs
     * @return array{0: AttendanceLog|null, 1: AttendanceLog|null}
     */
    private function pickScans(Collection $logs, CarbonImmutable $middle): array
    {
        $gps = $logs->where('source', AttendanceSource::Gps);
        $machine = $logs->where('source', '!=', AttendanceSource::Gps);

        $checkIn = $machine->filter(fn (AttendanceLog $log): bool => $log->scanned_at->lessThanOrEqualTo($middle))
            ->merge($gps->where('punch_code', self::GPS_IN))
            ->sortBy('scanned_at')
            ->first();

        $checkOut = $machine->filter(fn (AttendanceLog $log): bool => $log->scanned_at->greaterThan($middle))
            ->merge($gps->where('punch_code', self::GPS_OUT))
            ->sortBy('scanned_at')
            ->last();

        return [$checkIn, $checkOut];
    }

    private function isWorkDay(Employee $employee, CarbonImmutable $workDate): bool
    {
        if (Holiday::query()->whereDate('date', $workDate)->exists()) {
            return false;
        }

        if (in_array($workDate->dayOfWeek, array_map('intval', (array) Setting::get('attendance.overtime_only_weekdays')), true)) {
            return false;
        }

        return $employee->shift?->isWorkDay($workDate) ?? $workDate->isWeekday();
    }

    private function lateMinutes(Employee $employee, CarbonImmutable $workDate, ?AttendanceLog $checkIn): int
    {
        $shift = $employee->shift;

        if ($shift === null || $checkIn === null) {
            return 0;
        }

        $start = $shift->startsAt($workDate);

        if ($checkIn->scanned_at->lessThanOrEqualTo($start->addMinutes($shift->late_tolerance_minutes))) {
            return 0;
        }

        return (int) $start->diffInMinutes($checkIn->scanned_at);
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function save(?Attendance $existing, Employee $employee, CarbonImmutable $workDate, array $attributes): Attendance
    {
        $attendance = $existing ?? new Attendance(['employee_id' => $employee->id, 'work_date' => $workDate]);
        $attendance->fill([...$attributes, 'shift_id' => $employee->shift_id]);
        $attendance->save();

        return $attendance;
    }
}
