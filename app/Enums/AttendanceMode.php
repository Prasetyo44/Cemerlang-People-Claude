<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

/**
 * Cara karyawan absen: kantor lewat mesin Magic Fiface, lapangan lewat GPS aplikasi Android,
 * atau keduanya (mesin sebagai cara utama, GPS aplikasi sebagai cadangan bila mesin bermasalah).
 */
enum AttendanceMode: string implements HasLabel
{
    case Machine = 'mesin';
    case Field = 'lapangan';
    case MachineAndGps = 'mesin_gps';

    public function getLabel(): string
    {
        return match ($this) {
            self::Machine => 'Mesin absensi (kantor)',
            self::Field => 'GPS aplikasi (lapangan)',
            self::MachineAndGps => 'Mesin + GPS (keduanya bisa)',
        };
    }

    /**
     * Boleh absen masuk dari HP. Karyawan mode mesin hanya boleh absen pulang dari HP setelah scan masuk di mesin.
     */
    public function allowsGpsClockIn(): bool
    {
        return $this !== self::Machine;
    }
}
