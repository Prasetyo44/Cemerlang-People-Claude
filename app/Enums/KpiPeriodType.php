<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

enum KpiPeriodType: string implements HasLabel
{
    case Monthly = 'bulanan';
    case Quarterly = 'triwulanan';
    case HalfYearly = 'semesteran';
    case Yearly = 'tahunan';

    public function getLabel(): string
    {
        return match ($this) {
            self::Monthly => 'Bulanan',
            self::Quarterly => 'Triwulanan',
            self::HalfYearly => 'Semesteran',
            self::Yearly => 'Tahunan',
        };
    }

    public function periodsPerYear(): int
    {
        return match ($this) {
            self::Monthly => 12,
            self::Quarterly => 4,
            self::HalfYearly => 2,
            self::Yearly => 1,
        };
    }

    public function periodLabel(int $year, int $number): string
    {
        return match ($this) {
            self::Monthly => ucfirst(now()->setDate($year, $number, 1)->translatedFormat('F Y')),
            self::Quarterly => "Triwulan {$number} {$year}",
            self::HalfYearly => "Semester {$number} {$year}",
            self::Yearly => "Tahun {$year}",
        };
    }

    /**
     * @return array<int, string>
     */
    public function periodOptions(int $year): array
    {
        $options = [];

        foreach (range(1, $this->periodsPerYear()) as $number) {
            $options[$number] = $this->periodLabel($year, $number);
        }

        return $options;
    }
}
