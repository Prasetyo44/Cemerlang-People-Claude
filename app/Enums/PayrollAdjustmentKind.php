<?php

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

enum PayrollAdjustmentKind: string implements HasColor, HasLabel
{
    case Underpaid = 'kurang_bayar';
    case Overpaid = 'lebih_bayar';

    public function getLabel(): string
    {
        return match ($this) {
            self::Underpaid => 'Gaji susulan (kurang bayar)',
            self::Overpaid => 'Kelebihan bayar (dipotong)',
        };
    }

    public function getColor(): string
    {
        return match ($this) {
            self::Underpaid => 'success',
            self::Overpaid => 'danger',
        };
    }
}
