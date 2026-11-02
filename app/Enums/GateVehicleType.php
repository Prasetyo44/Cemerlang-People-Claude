<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

enum GateVehicleType: string implements HasLabel
{
    case None = 'tanpa_kendaraan';
    case Motorcycle = 'motor';
    case Car = 'mobil';
    case Truck = 'truk_pickup';

    public function getLabel(): string
    {
        return match ($this) {
            self::None => 'Tanpa kendaraan / jalan kaki',
            self::Motorcycle => 'Motor',
            self::Car => 'Mobil',
            self::Truck => 'Truk / pick up',
        };
    }

    /**
     * Mobil dan truk wajib difoto bagian dalamnya (kabin/bak) saat keluar dan kembali.
     */
    public function needsCabinPhoto(): bool
    {
        return in_array($this, [self::Car, self::Truck], true);
    }
}
