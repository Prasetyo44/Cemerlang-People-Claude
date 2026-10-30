<?php

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

enum InventoryStatus: string implements HasColor, HasLabel
{
    case InUse = 'digunakan';
    case Spare = 'cadangan';
    case InRepair = 'dalam_perbaikan';
    case Archived = 'diarsipkan';

    public function getLabel(): string
    {
        return match ($this) {
            self::InUse => 'Digunakan',
            self::Spare => 'Cadangan',
            self::InRepair => 'Dalam perbaikan',
            self::Archived => 'Diarsipkan',
        };
    }

    public function getColor(): string
    {
        return match ($this) {
            self::InUse => 'success',
            self::Spare => 'info',
            self::InRepair => 'warning',
            self::Archived => 'gray',
        };
    }
}
