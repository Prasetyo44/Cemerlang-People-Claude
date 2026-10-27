<?php

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

enum AttendanceStatus: string implements HasColor, HasLabel
{
    case Present = 'hadir';
    case Late = 'terlambat';
    case Absent = 'alpa';
    case Leave = 'cuti';
    case Permission = 'izin';
    case Sick = 'sakit';
    case FieldDuty = 'dinas_luar';
    case Holiday = 'libur';

    public function getLabel(): string
    {
        return match ($this) {
            self::Present => 'Hadir',
            self::Late => 'Terlambat',
            self::Absent => 'Alpa',
            self::Leave => 'Cuti',
            self::Permission => 'Izin',
            self::Sick => 'Sakit',
            self::FieldDuty => 'Dinas Luar',
            self::Holiday => 'Libur',
        };
    }

    public function getColor(): string
    {
        return match ($this) {
            self::Present => 'success',
            self::Late => 'warning',
            self::Absent => 'danger',
            self::Leave, self::Permission, self::FieldDuty => 'info',
            self::Sick => 'primary',
            self::Holiday => 'gray',
        };
    }
}
