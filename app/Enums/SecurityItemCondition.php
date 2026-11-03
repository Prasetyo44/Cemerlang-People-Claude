<?php

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

/**
 * Kondisi barang inventaris pos jaga saat serah terima.
 */
enum SecurityItemCondition: string implements HasColor, HasLabel
{
    case Good = 'baik';
    case Damaged = 'rusak';
    case Missing = 'hilang';

    public function getLabel(): string
    {
        return match ($this) {
            self::Good => 'Baik',
            self::Damaged => 'Rusak / pecah',
            self::Missing => 'Hilang / kurang',
        };
    }

    public function getColor(): string
    {
        return match ($this) {
            self::Good => 'success',
            self::Damaged => 'danger',
            self::Missing => 'warning',
        };
    }
}
