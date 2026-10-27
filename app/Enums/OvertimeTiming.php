<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

/**
 * Kapan lembur dilakukan relatif terhadap shift normal.
 */
enum OvertimeTiming: string implements HasLabel
{
    case BeforeShift = 'sebelum_shift';
    case AfterShift = 'setelah_shift';
    case DayOff = 'hari_libur';

    public function getLabel(): string
    {
        return match ($this) {
            self::BeforeShift => 'Sebelum jam kerja',
            self::AfterShift => 'Setelah jam kerja',
            self::DayOff => 'Hari libur',
        };
    }
}
