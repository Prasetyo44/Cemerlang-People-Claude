<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

/**
 * Jenjang jabatan, dari terendah ke tertinggi. Nilai angka dipakai untuk membandingkan hierarki.
 */
enum PositionLevel: int implements HasLabel
{
    case Staff = 0;
    case Kepala = 1;
    case Manager = 2;
    case GeneralManager = 3;
    case Director = 4;
    case PresidentDirector = 5;

    public function getLabel(): string
    {
        return match ($this) {
            self::Staff => 'Staff / Operasional',
            self::Kepala => 'Kepala',
            self::Manager => 'Manager',
            self::GeneralManager => 'General Manager',
            self::Director => 'Direksi',
            self::PresidentDirector => 'President Director',
        };
    }
}
