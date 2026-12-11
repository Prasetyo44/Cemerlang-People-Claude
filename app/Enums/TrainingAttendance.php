<?php

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

/**
 * Kehadiran peserta pelatihan.
 */
enum TrainingAttendance: string implements HasColor, HasLabel
{
    case Registered = 'terdaftar';
    case Attended = 'hadir';
    case Absent = 'tidak_hadir';

    public function getLabel(): string
    {
        return match ($this) {
            self::Registered => 'Terdaftar',
            self::Attended => 'Hadir',
            self::Absent => 'Tidak hadir',
        };
    }

    public function getColor(): string
    {
        return match ($this) {
            self::Registered => 'gray',
            self::Attended => 'success',
            self::Absent => 'danger',
        };
    }
}
