<?php

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

/**
 * Tingkat kejadian K3, dari hampir celaka sampai berat. "Hilang hari kerja" dan "Berat" dihitung sebagai kecelakaan yang menghentikan kerja.
 */
enum IncidentSeverity: string implements HasColor, HasLabel
{
    case NearMiss = 'hampir_celaka';
    case FirstAid = 'p3k';
    case Medical = 'berobat';
    case LostTime = 'hilang_hari_kerja';
    case Severe = 'berat';

    public function getLabel(): string
    {
        return match ($this) {
            self::NearMiss => 'Hampir celaka (tidak ada korban)',
            self::FirstAid => 'Ringan (cukup P3K)',
            self::Medical => 'Perlu berobat ke klinik/RS',
            self::LostTime => 'Tidak bisa bekerja (hilang hari kerja)',
            self::Severe => 'Berat / cacat / meninggal',
        };
    }

    public function shortLabel(): string
    {
        return match ($this) {
            self::NearMiss => 'Hampir celaka',
            self::FirstAid => 'Ringan',
            self::Medical => 'Berobat',
            self::LostTime => 'Hilang hari kerja',
            self::Severe => 'Berat',
        };
    }

    public function getColor(): string
    {
        return match ($this) {
            self::NearMiss => 'gray',
            self::FirstAid => 'info',
            self::Medical => 'warning',
            self::LostTime, self::Severe => 'danger',
        };
    }

    /**
     * Kecelakaan yang membuat karyawan tidak bisa bekerja; dipakai untuk "hari tanpa kecelakaan".
     */
    public function stopsWork(): bool
    {
        return in_array($this, [self::LostTime, self::Severe], true);
    }
}
