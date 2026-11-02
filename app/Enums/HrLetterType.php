<?php

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

enum HrLetterType: string implements HasColor, HasLabel
{
    case Warning1 = 'sp1';
    case Warning2 = 'sp2';
    case Warning3 = 'sp3';
    case EmploymentCertificate = 'keterangan_kerja';
    case ExperienceLetter = 'paklaring';

    public function getLabel(): string
    {
        return match ($this) {
            self::Warning1 => 'SP 1',
            self::Warning2 => 'SP 2',
            self::Warning3 => 'SP 3',
            self::EmploymentCertificate => 'Surat keterangan kerja',
            self::ExperienceLetter => 'Paklaring',
        };
    }

    public function title(): string
    {
        return match ($this) {
            self::Warning1 => 'Surat Peringatan Pertama (SP-1)',
            self::Warning2 => 'Surat Peringatan Kedua (SP-2)',
            self::Warning3 => 'Surat Peringatan Ketiga / Terakhir (SP-3)',
            self::EmploymentCertificate => 'Surat Keterangan Kerja',
            self::ExperienceLetter => 'Surat Keterangan Pengalaman Kerja',
        };
    }

    /**
     * Kode di nomor surat, misalnya 001/SP1/HRD/XI/2026.
     */
    public function code(): string
    {
        return match ($this) {
            self::Warning1 => 'SP1',
            self::Warning2 => 'SP2',
            self::Warning3 => 'SP3',
            self::EmploymentCertificate => 'SKK',
            self::ExperienceLetter => 'PKL',
        };
    }

    public function isWarning(): bool
    {
        return $this->warningLevel() > 0;
    }

    public function warningLevel(): int
    {
        return match ($this) {
            self::Warning1 => 1,
            self::Warning2 => 2,
            self::Warning3 => 3,
            default => 0,
        };
    }

    public function getColor(): string
    {
        return match ($this) {
            self::Warning1 => 'warning',
            self::Warning2, self::Warning3 => 'danger',
            default => 'info',
        };
    }
}
