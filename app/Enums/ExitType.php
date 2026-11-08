<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

enum ExitType: string implements HasLabel
{
    case Resignation = 'resign';
    case ContractEnded = 'kontrak_habis';
    case Termination = 'phk';
    case Retirement = 'pensiun';
    case Deceased = 'meninggal';

    public function getLabel(): string
    {
        return match ($this) {
            self::Resignation => 'Mengundurkan diri (resign)',
            self::ContractEnded => 'Kontrak habis / tidak diperpanjang',
            self::Termination => 'PHK',
            self::Retirement => 'Pensiun',
            self::Deceased => 'Meninggal dunia',
        };
    }
}
