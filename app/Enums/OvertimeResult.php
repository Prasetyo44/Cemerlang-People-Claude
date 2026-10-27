<?php

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

/**
 * Realisasi pekerjaan lembur yang diisi setelah lembur selesai.
 */
enum OvertimeResult: string implements HasColor, HasLabel
{
    case Done = 'selesai';
    case Unfinished = 'belum_selesai';
    case NotCarriedOut = 'tidak_terlaksana';

    public function getLabel(): string
    {
        return match ($this) {
            self::Done => 'Selesai',
            self::Unfinished => 'Belum selesai',
            self::NotCarriedOut => 'Tidak terlaksana',
        };
    }

    public function getColor(): string
    {
        return match ($this) {
            self::Done => 'success',
            self::Unfinished => 'warning',
            self::NotCarriedOut => 'danger',
        };
    }
}
