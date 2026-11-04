<?php

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

/**
 * Status kunjungan customer ke perusahaan.
 */
enum GuestVisitStatus: string implements HasColor, HasLabel
{
    case Scheduled = 'dijadwalkan';
    case Arrived = 'datang';
    case Finished = 'selesai';
    case Cancelled = 'batal';

    public function getLabel(): string
    {
        return match ($this) {
            self::Scheduled => 'Dijadwalkan',
            self::Arrived => 'Sedang berkunjung',
            self::Finished => 'Selesai',
            self::Cancelled => 'Batal',
        };
    }

    public function getColor(): string
    {
        return match ($this) {
            self::Scheduled => 'warning',
            self::Arrived => 'info',
            self::Finished => 'success',
            self::Cancelled => 'gray',
        };
    }
}
