<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

enum EmploymentType: string implements HasLabel
{
    case Permanent = 'tetap';
    case Contract = 'kontrak';
    case DailyWorker = 'harian_lepas';

    public function getLabel(): string
    {
        return match ($this) {
            self::Permanent => 'Tetap',
            self::Contract => 'Kontrak',
            self::DailyWorker => 'Harian Lepas',
        };
    }
}
