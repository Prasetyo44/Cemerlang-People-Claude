<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

enum RepairAssetType: string implements HasLabel
{
    case Tool = 'alat';
    case Machine = 'mesin';
    case Vehicle = 'kendaraan';
    case Facility = 'fasilitas';

    public function getLabel(): string
    {
        return match ($this) {
            self::Tool => 'Alat',
            self::Machine => 'Mesin',
            self::Vehicle => 'Kendaraan',
            self::Facility => 'Fasilitas gedung (AC, listrik, air)',
        };
    }
}
