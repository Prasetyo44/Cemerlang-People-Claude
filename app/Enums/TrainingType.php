<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

/**
 * Pelatihan diadakan sendiri oleh perusahaan atau oleh lembaga luar.
 */
enum TrainingType: string implements HasLabel
{
    case Internal = 'internal';
    case External = 'eksternal';

    public function getLabel(): string
    {
        return match ($this) {
            self::Internal => 'Internal',
            self::External => 'Eksternal (lembaga luar)',
        };
    }
}
