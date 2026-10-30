<?php

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

enum InventoryCondition: string implements HasColor, HasLabel
{
    case Good = 'baik';
    case NeedsRepair = 'perlu_perbaikan';
    case Broken = 'rusak';

    public function getLabel(): string
    {
        return match ($this) {
            self::Good => 'Baik',
            self::NeedsRepair => 'Perlu perbaikan',
            self::Broken => 'Rusak',
        };
    }

    public function getColor(): string
    {
        return match ($this) {
            self::Good => 'success',
            self::NeedsRepair => 'warning',
            self::Broken => 'danger',
        };
    }
}
