<?php

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

/**
 * Tahap pelatihan: direncanakan, selesai (hasil peserta sudah dicatat), atau dibatalkan.
 */
enum TrainingStatus: string implements HasColor, HasLabel
{
    case Planned = 'rencana';
    case Completed = 'selesai';
    case Cancelled = 'batal';

    public function getLabel(): string
    {
        return match ($this) {
            self::Planned => 'Direncanakan',
            self::Completed => 'Selesai',
            self::Cancelled => 'Dibatalkan',
        };
    }

    public function getColor(): string
    {
        return match ($this) {
            self::Planned => 'warning',
            self::Completed => 'success',
            self::Cancelled => 'gray',
        };
    }
}
