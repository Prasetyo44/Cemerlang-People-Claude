<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

/**
 * PKWT = kontrak dengan jangka waktu; PKWTT = karyawan tetap.
 */
enum ContractType: string implements HasLabel
{
    case Fixed = 'pkwt';
    case Permanent = 'pkwtt';

    public function getLabel(): string
    {
        return match ($this) {
            self::Fixed => 'PKWT (kontrak)',
            self::Permanent => 'PKWTT (karyawan tetap)',
        };
    }

    public function title(): string
    {
        return match ($this) {
            self::Fixed => 'Perjanjian Kerja Waktu Tertentu',
            self::Permanent => 'Perjanjian Kerja Waktu Tidak Tertentu',
        };
    }
}
