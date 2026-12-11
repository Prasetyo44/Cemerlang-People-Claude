<?php

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

/**
 * Tahap usulan mutasi/promosi: menunggu keputusan Direksi, disetujui (SK terbit, menunggu tanggal berlaku), berlaku, ditolak, dibatalkan.
 */
enum MovementStatus: string implements HasColor, HasLabel
{
    case Pending = 'menunggu';
    case Approved = 'disetujui';
    case Applied = 'berlaku';
    case Rejected = 'ditolak';
    case Cancelled = 'dibatalkan';

    public function getLabel(): string
    {
        return match ($this) {
            self::Pending => 'Menunggu Direksi',
            self::Approved => 'Disetujui, menunggu tanggal berlaku',
            self::Applied => 'Sudah berlaku',
            self::Rejected => 'Ditolak',
            self::Cancelled => 'Dibatalkan',
        };
    }

    public function getColor(): string
    {
        return match ($this) {
            self::Pending => 'warning',
            self::Approved => 'info',
            self::Applied => 'success',
            self::Rejected => 'danger',
            self::Cancelled => 'gray',
        };
    }
}
