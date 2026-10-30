<?php

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

enum RepairPriority: string implements HasColor, HasLabel
{
    case Normal = 'normal';
    case High = 'tinggi';
    case Emergency = 'darurat';

    public function getLabel(): string
    {
        return match ($this) {
            self::Normal => 'Normal',
            self::High => 'Tinggi',
            self::Emergency => 'Darurat',
        };
    }

    public function getColor(): string
    {
        return match ($this) {
            self::Normal => 'gray',
            self::High => 'warning',
            self::Emergency => 'danger',
        };
    }
}
