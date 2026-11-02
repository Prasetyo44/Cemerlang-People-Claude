<?php

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

/**
 * Status biodata karyawan: diisi sendiri oleh karyawan, lalu diverifikasi HRD.
 */
enum BiodataStatus: string implements HasColor, HasLabel
{
    case Empty = 'belum_diisi';
    case Submitted = 'menunggu_verifikasi';
    case NeedsRevision = 'perlu_perbaikan';
    case Verified = 'terverifikasi';

    public function getLabel(): string
    {
        return match ($this) {
            self::Empty => 'Belum diisi',
            self::Submitted => 'Menunggu verifikasi HRD',
            self::NeedsRevision => 'Perlu diperbaiki',
            self::Verified => 'Terverifikasi',
        };
    }

    public function getColor(): string
    {
        return match ($this) {
            self::Empty => 'gray',
            self::Submitted => 'warning',
            self::NeedsRevision => 'danger',
            self::Verified => 'success',
        };
    }

    /**
     * Karyawan masih boleh mengisi atau mengubah biodatanya.
     */
    public function isEditableByEmployee(): bool
    {
        return in_array($this, [self::Empty, self::Submitted, self::NeedsRevision], true);
    }
}
