<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

/**
 * Cara karyawan absen: kantor lewat mesin Magic Fiface, lapangan lewat GPS aplikasi Android.
 */
enum AttendanceMode: string implements HasLabel
{
    case Machine = 'mesin';
    case Field = 'lapangan';

    public function getLabel(): string
    {
        return match ($this) {
            self::Machine => 'Mesin absensi (kantor)',
            self::Field => 'GPS aplikasi (lapangan)',
        };
    }
}
