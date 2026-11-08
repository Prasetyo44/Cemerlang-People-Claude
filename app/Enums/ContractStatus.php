<?php

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

/**
 * Draft (HRD) → Menunggu Direksi → Menunggu karyawan → Ditandatangani, atau Dibatalkan.
 */
enum ContractStatus: string implements HasColor, HasLabel
{
    case Draft = 'draft';
    case AwaitingCompany = 'menunggu_direksi';
    case AwaitingEmployee = 'menunggu_karyawan';
    case Signed = 'ditandatangani';
    case Cancelled = 'dibatalkan';

    public function getLabel(): string
    {
        return match ($this) {
            self::Draft => 'Draft',
            self::AwaitingCompany => 'Menunggu tanda tangan Direksi',
            self::AwaitingEmployee => 'Menunggu tanda tangan karyawan',
            self::Signed => 'Ditandatangani',
            self::Cancelled => 'Dibatalkan',
        };
    }

    public function getColor(): string
    {
        return match ($this) {
            self::Draft => 'gray',
            self::AwaitingCompany, self::AwaitingEmployee => 'warning',
            self::Signed => 'success',
            self::Cancelled => 'danger',
        };
    }
}
