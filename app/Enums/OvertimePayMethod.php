<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

/**
 * Cara menghitung bayaran satu jenis lembur. Ditentukan HRD/Tim IT di menu Jenis Lembur.
 */
enum OvertimePayMethod: string implements HasLabel
{
    case EmployeeRate = 'tarif_karyawan';
    case FixedHourly = 'tarif_per_jam';
    case PerPerson = 'per_orang';
    case PerUnit = 'borongan';

    public function getLabel(): string
    {
        return match ($this) {
            self::EmployeeRate => 'Per jam × tarif lembur masing-masing karyawan (Data Gaji)',
            self::FixedHourly => 'Per jam × tarif tetap jenis lembur ini',
            self::PerPerson => 'Nominal tetap per orang per SPL',
            self::PerUnit => 'Borongan: jumlah hasil × tarif per satuan',
        };
    }

    public function isHourly(): bool
    {
        return in_array($this, [self::EmployeeRate, self::FixedHourly], true);
    }
}
