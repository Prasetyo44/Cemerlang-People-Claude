<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

/**
 * Kategori barang nonbahan baku. Bahan baku produksi tidak lewat menu ini.
 */
enum PurchaseCategory: string implements HasLabel
{
    case OfficeEquipment = 'peralatan_kantor';
    case It = 'it';
    case Maintenance = 'maintenance';
    case Operational = 'operasional';
    case Other = 'lainnya';

    public function getLabel(): string
    {
        return match ($this) {
            self::OfficeEquipment => 'Peralatan kantor',
            self::It => 'IT',
            self::Maintenance => 'Maintenance/suku cadang',
            self::Operational => 'Perlengkapan operasional',
            self::Other => 'Lainnya (nonbahan baku)',
        };
    }
}
