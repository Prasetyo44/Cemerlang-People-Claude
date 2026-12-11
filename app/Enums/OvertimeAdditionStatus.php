<?php

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

/**
 * Status peserta tambahan SPL (ditambahkan setelah SPL diajukan). Peserta awal tidak punya status ini.
 */
enum OvertimeAdditionStatus: string implements HasColor, HasLabel
{
    case Pending = 'menunggu';
    case Approved = 'disetujui';
    case Rejected = 'ditolak';

    public function getLabel(): string
    {
        return match ($this) {
            self::Pending => 'Tambahan, menunggu persetujuan',
            self::Approved => 'Tambahan, disetujui',
            self::Rejected => 'Tambahan, ditolak',
        };
    }

    public function getColor(): string
    {
        return match ($this) {
            self::Pending => 'warning',
            self::Approved => 'success',
            self::Rejected => 'danger',
        };
    }
}
