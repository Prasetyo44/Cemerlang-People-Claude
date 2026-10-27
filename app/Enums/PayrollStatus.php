<?php

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

enum PayrollStatus: string implements HasColor, HasLabel
{
    case Draft = 'draft';
    case Final = 'final';
    case Paid = 'dibayar';

    public function getLabel(): string
    {
        return match ($this) {
            self::Draft => 'Draft',
            self::Final => 'Dikonfirmasi Direksi',
            self::Paid => 'Sudah dibayar',
        };
    }

    public function getColor(): string
    {
        return match ($this) {
            self::Draft => 'gray',
            self::Final => 'warning',
            self::Paid => 'success',
        };
    }
}
