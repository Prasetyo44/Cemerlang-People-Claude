<?php

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

/**
 * Tahap satu putaran penilaian 360: disiapkan HRD, berjalan (penilai mengisi), ditutup (hasil dicek HRD), terbit (karyawan melihat).
 */
enum Review360Status: string implements HasColor, HasLabel
{
    case Draft = 'draf';
    case Open = 'berjalan';
    case Closed = 'ditutup';
    case Published = 'terbit';

    public function getLabel(): string
    {
        return match ($this) {
            self::Draft => 'Disiapkan',
            self::Open => 'Sedang diisi',
            self::Closed => 'Ditutup',
            self::Published => 'Hasil terbit',
        };
    }

    public function getColor(): string
    {
        return match ($this) {
            self::Draft => 'gray',
            self::Open => 'warning',
            self::Closed => 'info',
            self::Published => 'success',
        };
    }
}
