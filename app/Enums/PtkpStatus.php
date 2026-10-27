<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

/**
 * Status PTKP karyawan. Menentukan PTKP setahun dan kategori TER (A/B/C) sesuai PP 58/2023.
 */
enum PtkpStatus: string implements HasLabel
{
    case Tk0 = 'TK/0';
    case Tk1 = 'TK/1';
    case Tk2 = 'TK/2';
    case Tk3 = 'TK/3';
    case K0 = 'K/0';
    case K1 = 'K/1';
    case K2 = 'K/2';
    case K3 = 'K/3';

    public function getLabel(): string
    {
        return $this->value;
    }

    public function annualAmount(): int
    {
        $married = str_starts_with($this->value, 'K/');
        $dependents = (int) substr($this->value, -1);

        return 54_000_000 + ($married ? 4_500_000 : 0) + $dependents * 4_500_000;
    }

    public function terCategory(): string
    {
        return match ($this) {
            self::Tk0, self::Tk1, self::K0 => 'A',
            self::Tk2, self::Tk3, self::K1, self::K2 => 'B',
            self::K3 => 'C',
        };
    }
}
