<?php

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

/**
 * Alasan keluar area perusahaan yang dicatat security.
 */
enum GatePassKind: string implements HasColor, HasLabel
{
    case FieldDuty = 'dinas_luar';
    case Permission = 'izin_keluar';
    case Delivery = 'pengiriman';
    case Other = 'lainnya';

    public function getLabel(): string
    {
        return match ($this) {
            self::FieldDuty => 'Dinas luar',
            self::Permission => 'Izin keluar',
            self::Delivery => 'Pengiriman barang',
            self::Other => 'Lainnya',
        };
    }

    public function getColor(): string
    {
        return match ($this) {
            self::FieldDuty => 'info',
            self::Permission => 'warning',
            self::Delivery => 'success',
            self::Other => 'gray',
        };
    }

    /**
     * Jenis pengajuan di HRIS yang menjadi dasar izin keluar karyawan. null = tidak perlu pengajuan.
     */
    public function requestKind(): ?RequestKind
    {
        return match ($this) {
            self::FieldDuty => RequestKind::FieldDuty,
            self::Permission => RequestKind::Permission,
            default => null,
        };
    }
}
