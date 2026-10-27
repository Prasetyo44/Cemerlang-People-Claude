<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

enum AttendanceSource: string implements HasLabel
{
    case Machine = 'mesin';
    case Gps = 'gps';
    case Manual = 'manual';

    public function getLabel(): string
    {
        return match ($this) {
            self::Machine => 'Mesin',
            self::Gps => 'GPS',
            self::Manual => 'Manual HRD',
        };
    }
}
