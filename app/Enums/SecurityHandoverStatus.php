<?php

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

/**
 * Status buku jaga satu giliran: diisi selama jaga, diserahkan di akhir shift, lalu diterima petugas berikutnya.
 */
enum SecurityHandoverStatus: string implements HasColor, HasLabel
{
    case Open = 'berjalan';
    case HandedOver = 'diserahkan';
    case Received = 'diterima';

    public function getLabel(): string
    {
        return match ($this) {
            self::Open => 'Sedang jaga',
            self::HandedOver => 'Menunggu diterima',
            self::Received => 'Sudah diterima',
        };
    }

    public function getColor(): string
    {
        return match ($this) {
            self::Open => 'info',
            self::HandedOver => 'warning',
            self::Received => 'success',
        };
    }
}
