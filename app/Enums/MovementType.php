<?php

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

/**
 * Jenis perpindahan karyawan: pindah departemen/cabang, naik jabatan, turun jabatan, atau rotasi jabatan setingkat.
 */
enum MovementType: string implements HasColor, HasLabel
{
    case Transfer = 'mutasi';
    case Promotion = 'promosi';
    case Demotion = 'demosi';
    case Rotation = 'rotasi';

    public function getLabel(): string
    {
        return match ($this) {
            self::Transfer => 'Mutasi',
            self::Promotion => 'Promosi',
            self::Demotion => 'Demosi',
            self::Rotation => 'Rotasi',
        };
    }

    public function title(): string
    {
        return 'Surat Keputusan '.$this->getLabel().' Karyawan';
    }

    /**
     * Kode di nomor SK, misalnya 001/SK-PRO/HRD/XII/2026.
     */
    public function code(): string
    {
        return match ($this) {
            self::Transfer => 'SK-MUT',
            self::Promotion => 'SK-PRO',
            self::Demotion => 'SK-DEM',
            self::Rotation => 'SK-ROT',
        };
    }

    public function getColor(): string
    {
        return match ($this) {
            self::Promotion => 'success',
            self::Demotion => 'danger',
            default => 'info',
        };
    }
}
