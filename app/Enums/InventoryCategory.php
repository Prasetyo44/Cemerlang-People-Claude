<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

enum InventoryCategory: string implements HasLabel
{
    case ComputerIt = 'komputer_it';
    case ProductionMachine = 'mesin_produksi';
    case LabEquipment = 'peralatan_lab';
    case WorkTool = 'peralatan_kerja';
    case Vehicle = 'kendaraan';
    case Furniture = 'furniture';
    case Electronics = 'elektronik';
    case Other = 'lainnya';

    public function getLabel(): string
    {
        return match ($this) {
            self::ComputerIt => 'Komputer & IT',
            self::ProductionMachine => 'Mesin produksi',
            self::LabEquipment => 'Peralatan laboratorium',
            self::WorkTool => 'Peralatan kerja',
            self::Vehicle => 'Kendaraan',
            self::Furniture => 'Furniture',
            self::Electronics => 'Elektronik',
            self::Other => 'Lainnya',
        };
    }
}
