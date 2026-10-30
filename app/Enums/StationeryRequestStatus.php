<?php

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

enum StationeryRequestStatus: string implements HasColor, HasLabel
{
    case Submitted = 'diajukan';
    case Prepared = 'disiapkan';
    case Issued = 'diserahkan';
    case Rejected = 'ditolak';
    case Cancelled = 'dibatalkan';

    public function getLabel(): string
    {
        return match ($this) {
            self::Submitted => 'Diajukan',
            self::Prepared => 'Disiapkan',
            self::Issued => 'Diserahkan',
            self::Rejected => 'Ditolak',
            self::Cancelled => 'Dibatalkan',
        };
    }

    public function getColor(): string
    {
        return match ($this) {
            self::Submitted => 'warning',
            self::Prepared => 'info',
            self::Issued => 'success',
            self::Rejected => 'danger',
            self::Cancelled => 'gray',
        };
    }
}
