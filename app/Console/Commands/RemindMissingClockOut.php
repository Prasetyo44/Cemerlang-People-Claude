<?php

namespace App\Console\Commands;

use App\Enums\AttendanceMode;
use App\Models\Attendance;
use App\Notifications\ActivityNotice;
use Carbon\CarbonImmutable;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;

/**
 * Mengingatkan karyawan yang sudah absen masuk tapi belum absen pulang, satu jam setelah shift-nya selesai.
 * Pengingat masuk ke lonceng web dan notifikasi HP. Dijalankan otomatis tiap 15 menit; tiap absensi diingatkan sekali.
 */
#[Signature('absensi:ingatkan-pulang')]
#[Description('Ingatkan karyawan yang lupa absen pulang')]
class RemindMissingClockOut extends Command
{
    /** Pengingat dikirim mulai 1 jam setelah shift selesai, dan tidak lagi setelah 4 jam. */
    private const AFTER_SHIFT_MINUTES = 60;

    private const GIVE_UP_MINUTES = 240;

    public function handle(): int
    {
        $now = CarbonImmutable::now();
        $sent = 0;

        Attendance::query()
            ->whereNotNull('check_in_at')
            ->whereNull('check_out_at')
            ->whereNull('employee_request_id')
            ->whereDate('work_date', '>=', $now->subDay()->toDateString())
            ->with(['employee.shift', 'employee.user'])
            ->each(function (Attendance $attendance) use ($now, &$sent): void {
                $employee = $attendance->employee;
                $shift = $employee?->shiftOn(CarbonImmutable::parse($attendance->work_date));
                $user = $employee?->user;

                if ($shift === null || $user === null || ! $employee->is_active) {
                    return;
                }

                $shiftEnd = $shift->endsAt(CarbonImmutable::parse($attendance->work_date));
                $minutesAfterShift = $shiftEnd->diffInMinutes($now, false);

                if ($minutesAfterShift < self::AFTER_SHIFT_MINUTES || $minutesAfterShift > self::GIVE_UP_MINUTES) {
                    return;
                }

                if (! Cache::add("pengingat-pulang:{$attendance->id}", true, now()->addDay())) {
                    return;
                }

                $user->notify(new ActivityNotice(
                    'Belum absen pulang',
                    match ($employee->attendance_mode) {
                        AttendanceMode::Field => 'Shift Anda sudah selesai pukul '.$shiftEnd->format('H:i').'. Jangan lupa absen pulang di aplikasi.',
                        AttendanceMode::MachineAndGps => 'Shift Anda sudah selesai pukul '.$shiftEnd->format('H:i').'. Scan pulang di mesin, atau absen pulang di aplikasi.',
                        AttendanceMode::Machine => 'Shift Anda sudah selesai pukul '.$shiftEnd->format('H:i').'. Scan pulang di mesin, atau absen pulang dari HP bila sedang di luar kantor.',
                    },
                    '/absensi',
                    'heroicon-o-clock',
                    'warning',
                ));
                $sent++;
            });

        $this->info("{$sent} pengingat absen pulang dikirim.");

        return self::SUCCESS;
    }
}
