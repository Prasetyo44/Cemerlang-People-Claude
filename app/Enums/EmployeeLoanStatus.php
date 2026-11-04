<?php

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

enum EmployeeLoanStatus: string implements HasColor, HasLabel
{
    case Pending = 'menunggu';
    case Active = 'berjalan';
    case Settled = 'lunas';
    case Rejected = 'ditolak';
    case Cancelled = 'dibatalkan';

    public function getLabel(): string
    {
        return match ($this) {
            self::Pending => 'Menunggu persetujuan',
            self::Active => 'Sedang dicicil',
            self::Settled => 'Lunas',
            self::Rejected => 'Ditolak',
            self::Cancelled => 'Dibatalkan',
        };
    }

    public function getColor(): string
    {
        return match ($this) {
            self::Pending => 'warning',
            self::Active => 'info',
            self::Settled => 'success',
            self::Rejected => 'danger',
            self::Cancelled => 'gray',
        };
    }
}
