<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

/**
 * Bulanan untuk karyawan tetap/kontrak, mingguan untuk Harian Lepas (bawaan Kamis–Rabu, diatur di Pengaturan Umum).
 */
enum PayFrequency: string implements HasLabel
{
    case Monthly = 'bulanan';
    case Weekly = 'mingguan';

    public function getLabel(): string
    {
        return match ($this) {
            self::Monthly => 'Bulanan',
            self::Weekly => 'Mingguan (Harian Lepas)',
        };
    }

    public static function forEmploymentType(?EmploymentType $type): self
    {
        return $type === EmploymentType::DailyWorker ? self::Weekly : self::Monthly;
    }
}
