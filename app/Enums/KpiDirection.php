<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

/**
 * Cara membaca capaian satu indikator KPI.
 */
enum KpiDirection: string implements HasLabel
{
    case Higher = 'higher';
    case Lower = 'lower';
    case Rating = 'rating';

    public function getLabel(): string
    {
        return match ($this) {
            self::Higher => 'Makin tinggi makin baik',
            self::Lower => 'Makin rendah makin baik',
            self::Rating => 'Skala perilaku 1–5',
        };
    }

    /**
     * Skor 0–120 dari capaian. Skala perilaku: 1=0, 2=50, 3=75, 4 (memenuhi harapan)=100, 5=120.
     */
    public function score(float $target, ?float $actual): ?float
    {
        if ($actual === null || $actual < 0) {
            return null;
        }

        return match ($this) {
            self::Rating => in_array($actual, [1.0, 2.0, 3.0, 4.0, 5.0], true) ? [0, 50, 75, 100, 120][(int) $actual - 1] : null,
            self::Higher => $target > 0 ? min(120, $actual / $target * 100) : null,
            self::Lower => $target > 0 ? ($actual == 0 ? 120 : min(120, $target / $actual * 100)) : null,
        };
    }
}
