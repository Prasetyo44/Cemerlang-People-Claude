<?php

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

/**
 * Status pencairan oleh Finance setelah pengajuan disetujui.
 */
enum PaymentStatus: string implements HasColor, HasLabel
{
    case Unpaid = 'belum_dibayar';
    case Paid = 'dibayar';

    public function getLabel(): string
    {
        return match ($this) {
            self::Unpaid => 'Belum dibayar',
            self::Paid => 'Sudah dibayar',
        };
    }

    public function getColor(): string
    {
        return match ($this) {
            self::Unpaid => 'warning',
            self::Paid => 'success',
        };
    }
}
