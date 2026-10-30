<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

/**
 * Kondisi aset saat dilaporkan rusak.
 */
enum RepairAssetCondition: string implements HasLabel
{
    case Unusable = 'tidak_bisa_dipakai';
    case Limited = 'terbatas';
    case Stopped = 'dihentikan';

    public function getLabel(): string
    {
        return match ($this) {
            self::Unusable => 'Tidak dapat digunakan',
            self::Limited => 'Dapat digunakan terbatas',
            self::Stopped => 'Dihentikan demi keselamatan',
        };
    }
}
