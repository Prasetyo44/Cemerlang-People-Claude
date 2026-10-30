<?php

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

/**
 * Alur e-tiket perbaikan: baru → ditangani Maintenance (sendiri, pihak ketiga, atau pengadaan) →
 * menunggu verifikasi pemohon → selesai.
 */
enum RepairTicketStatus: string implements HasColor, HasLabel
{
    case New = 'baru';
    case InProgress = 'dikerjakan';
    case AtVendor = 'di_pihak_ketiga';
    case AwaitingProcurement = 'menunggu_pengadaan';
    case AwaitingVerification = 'menunggu_verifikasi';
    case Done = 'selesai';
    case Cancelled = 'dibatalkan';

    public function getLabel(): string
    {
        return match ($this) {
            self::New => 'Baru',
            self::InProgress => 'Dalam pengerjaan',
            self::AtVendor => 'Menunggu pihak ketiga',
            self::AwaitingProcurement => 'Menunggu pengadaan',
            self::AwaitingVerification => 'Menunggu verifikasi',
            self::Done => 'Selesai',
            self::Cancelled => 'Dibatalkan',
        };
    }

    public function getColor(): string
    {
        return match ($this) {
            self::New => 'warning',
            self::InProgress, self::AtVendor, self::AwaitingProcurement => 'info',
            self::AwaitingVerification => 'warning',
            self::Done => 'success',
            self::Cancelled => 'gray',
        };
    }

    /**
     * Tahap yang masih dipegang Maintenance.
     *
     * @return list<self>
     */
    public static function handling(): array
    {
        return [self::New, self::InProgress, self::AtVendor, self::AwaitingProcurement];
    }

    /**
     * @return list<self>
     */
    public static function open(): array
    {
        return [...self::handling(), self::AwaitingVerification];
    }
}
