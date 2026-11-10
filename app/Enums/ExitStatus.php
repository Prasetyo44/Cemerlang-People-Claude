<?php

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

/**
 * Diajukan (resign dari karyawan) → Diproses HRD (cek pengembalian barang) → Selesai (akun dinonaktifkan), atau Ditolak/Dibatalkan.
 */
enum ExitStatus: string implements HasColor, HasLabel
{
    case Submitted = 'diajukan';
    case Processing = 'diproses';
    case Completed = 'selesai';
    case Rejected = 'ditolak';
    case Cancelled = 'dibatalkan';

    public function getLabel(): string
    {
        return match ($this) {
            self::Submitted => 'Diajukan',
            self::Processing => 'Diproses HRD',
            self::Completed => 'Selesai',
            self::Rejected => 'Ditolak',
            self::Cancelled => 'Dibatalkan',
        };
    }

    public function getColor(): string
    {
        return match ($this) {
            self::Submitted => 'warning',
            self::Processing => 'info',
            self::Completed => 'success',
            self::Rejected, self::Cancelled => 'gray',
        };
    }

    public function isOpen(): bool
    {
        return in_array($this, [self::Submitted, self::Processing], true);
    }
}
