<?php

namespace App\Services;

use App\Enums\OvertimeTiming;
use App\Enums\RequestStatus;
use App\Models\Attendance;
use App\Models\OvertimeParticipant;
use App\Models\Setting;
use Carbon\CarbonImmutable;

/**
 * Menghitung lembur sah dari absensi aktual: hanya waktu di luar jam normal yang tercakup SPL disetujui.
 *
 * Sebelum shift: dari mulai SPL (atau absen masuk bila lebih lambat) sampai jam masuk normal.
 * Setelah shift: dari jam pulang normal sampai absen pulang aktual.
 * Hari libur: seluruh waktu kerja aktual dikurangi istirahat.
 * Pembulatan: sisa 30 menit atau lebih dibulatkan ke atas menjadi satu jam (2 jam 58 menit = 3 jam).
 */
class OvertimeCalculator
{
    public function __construct(private WorkCalendar $calendar) {}

    /**
     * Menghitung ulang semua peserta SPL disetujui milik karyawan pada tanggal kerja ini. Dipanggil setiap absensi berubah.
     */
    public function refreshFor(int $employeeId, CarbonImmutable $workDate): void
    {
        OvertimeParticipant::query()
            ->where('employee_id', $employeeId)
            ->whereHas('overtimeRequest', fn ($query) => $query->whereDate('work_date', $workDate)->where('status', RequestStatus::Approved))
            ->with(['overtimeRequest', 'employee.department', 'employee.shift'])
            ->get()
            ->each(fn (OvertimeParticipant $participant) => $this->refresh($participant));
    }

    public function refresh(OvertimeParticipant $participant): void
    {
        $participant->fill($this->calculate($participant))->save();
    }

    /**
     * @return array{actual_minutes: int, paid_hours: int, multiplier: float, meal_allowance: int, calculation_note: string|null}
     */
    public function calculate(OvertimeParticipant $participant): array
    {
        $request = $participant->overtimeRequest;
        $multiplier = $this->multiplier($request->work_date);

        if ($request->status !== RequestStatus::Approved) {
            return $this->empty($multiplier, 'SPL belum disetujui');
        }

        if (! $participant->isCounted()) {
            return $this->empty($multiplier, $participant->isPendingAddition() ? 'Peserta tambahan belum disetujui' : 'Peserta tambahan ditolak');
        }

        $attendance = Attendance::query()
            ->where('employee_id', $participant->employee_id)
            ->whereDate('work_date', $request->work_date)
            ->first();

        if ($attendance?->check_in_at === null) {
            return $this->empty($multiplier, 'Belum ada absen masuk');
        }

        if ($attendance->check_out_at === null) {
            return $this->empty($multiplier, 'Belum ada absen pulang');
        }

        [$start, $end, $breakMinutes] = match ($request->timing) {
            OvertimeTiming::BeforeShift => [
                $this->latest($attendance->check_in_at, $request->start_at),
                $this->earliest($attendance->check_out_at, $request->end_at, $participant->regular_start_at),
                $request->break_minutes,
            ],
            OvertimeTiming::AfterShift => [
                $this->latest($attendance->check_in_at, $participant->regular_end_at),
                $attendance->check_out_at,
                $request->break_minutes,
            ],
            OvertimeTiming::DayOff => [
                $attendance->check_in_at,
                $attendance->check_out_at,
                max($request->break_minutes, $this->shiftBreak($participant, $attendance)),
            ],
        };

        $minutes = $end->greaterThan($start) ? max(0, (int) floor($start->diffInMinutes($end)) - $breakMinutes) : 0;

        if ($minutes === 0) {
            return $this->empty($multiplier, 'Tidak ada waktu kerja di luar jam normal');
        }

        return [
            'actual_minutes' => $minutes,
            'paid_hours' => self::roundHours($minutes),
            'multiplier' => $multiplier,
            'meal_allowance' => $this->mealAllowance($participant, $minutes),
            'calculation_note' => null,
        ];
    }

    public static function roundHours(int $minutes): int
    {
        return intdiv(max(0, $minutes) + 30, 60);
    }

    private function multiplier(CarbonImmutable $workDate): float
    {
        if ($workDate->isSunday()) {
            return (float) Setting::get('overtime.sunday_multiplier');
        }

        if ($workDate->isSaturday()) {
            return (float) Setting::get('overtime.saturday_multiplier');
        }

        return $this->calendar->isNationalHoliday($workDate) ? (float) Setting::get('overtime.holiday_multiplier') : 1.0;
    }

    private function mealAllowance(OvertimeParticipant $participant, int $minutes): int
    {
        if ($minutes < (int) Setting::get('overtime.meal_min_minutes') || $participant->overtimeRequest->effectiveType()?->gets_meal_allowance === false) {
            return 0;
        }

        if (in_array($participant->employee->department_id, array_map('intval', (array) Setting::get('overtime.meal_excluded_department_ids')), true)) {
            return 0;
        }

        $department = mb_strtolower((string) $participant->employee->department?->name);

        foreach ((array) Setting::get('overtime.meal_excluded_departments') as $excluded) {
            if (trim((string) $excluded) !== '' && str_contains($department, mb_strtolower(trim((string) $excluded)))) {
                return 0;
            }
        }

        return (int) Setting::get('overtime.meal_allowance');
    }

    /**
     * Lembur hari libur lebih dari 5 jam dipotong istirahat shift, kecuali SPL mencatat istirahat lebih panjang.
     */
    private function shiftBreak(OvertimeParticipant $participant, Attendance $attendance): int
    {
        $span = $attendance->check_in_at->diffInMinutes($attendance->check_out_at);

        return $span >= 300 ? (int) (($participant->employee->shiftOn($participant->overtimeRequest->work_date) ?? $participant->employee->shift)?->break_minutes ?? 0) : 0;
    }

    /**
     * @return array{actual_minutes: int, paid_hours: int, multiplier: float, meal_allowance: int, calculation_note: string}
     */
    private function empty(float $multiplier, string $note): array
    {
        return ['actual_minutes' => 0, 'paid_hours' => 0, 'multiplier' => $multiplier, 'meal_allowance' => 0, 'calculation_note' => $note];
    }

    private function latest(CarbonImmutable ...$times): CarbonImmutable
    {
        return collect($times)->sortBy(fn (CarbonImmutable $time): int => $time->getTimestamp())->last();
    }

    private function earliest(CarbonImmutable ...$times): CarbonImmutable
    {
        return collect($times)->sortBy(fn (CarbonImmutable $time): int => $time->getTimestamp())->first();
    }
}
