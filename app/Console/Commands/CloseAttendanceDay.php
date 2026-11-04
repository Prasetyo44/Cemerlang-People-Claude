<?php

namespace App\Console\Commands;

use App\Enums\AttendanceStatus;
use App\Models\Employee;
use App\Services\AttendanceProcessor;
use Carbon\CarbonImmutable;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

/**
 * Menutup absensi satu hari untuk semua karyawan aktif: yang tidak scan sama sekali di hari kerja tercatat Alpa (A).
 * Karyawan yang cuti/izin/sakit, hari libur, dan bulan yang sudah ditutup HRD tidak diubah.
 * Dijalankan otomatis tiap pagi untuk hari kemarin.
 */
#[Signature('absensi:tutup-hari {tanggal? : Tanggal kerja (YYYY-MM-DD), bawaan kemarin}')]
#[Description('Catat Alpa untuk karyawan yang tidak absen sama sekali di hari kerja')]
class CloseAttendanceDay extends Command
{
    public function handle(AttendanceProcessor $processor): int
    {
        $date = $this->argument('tanggal') !== null
            ? CarbonImmutable::parse($this->argument('tanggal'))->startOfDay()
            : CarbonImmutable::yesterday();

        if (! $date->isBefore(CarbonImmutable::today())) {
            $this->error('Hanya hari yang sudah lewat yang bisa ditutup.');

            return self::FAILURE;
        }

        $absent = 0;

        Employee::query()
            ->where('is_active', true)
            ->where(fn ($query) => $query->whereNull('join_date')->orWhereDate('join_date', '<=', $date))
            ->where(fn ($query) => $query->whereNull('resign_date')->orWhereDate('resign_date', '>=', $date))
            ->with('shift')
            ->each(function (Employee $employee) use ($processor, $date, &$absent): void {
                $attendance = $processor->process($employee, $date);

                if ($attendance?->wasRecentlyCreated && $attendance->status === AttendanceStatus::Absent) {
                    $absent++;
                }
            });

        $this->info("Absensi {$date->translatedFormat('j F Y')} ditutup: {$absent} karyawan baru tercatat Alpa.");

        return self::SUCCESS;
    }
}
