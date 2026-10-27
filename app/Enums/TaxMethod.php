<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

/**
 * Cara menentukan PPh 21 per karyawan.
 */
enum TaxMethod: string implements HasLabel
{
    case Ter = 'ter';
    case Manual = 'manual';
    case None = 'tanpa';

    public function getLabel(): string
    {
        return match ($this) {
            self::Ter => 'Dihitung sistem (TER)',
            self::Manual => 'Diisi manual oleh Direksi',
            self::None => 'Tidak dipotong',
        };
    }
}
