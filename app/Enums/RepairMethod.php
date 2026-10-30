<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

/**
 * Keputusan Maintenance setelah memeriksa kerusakan.
 */
enum RepairMethod: string implements HasLabel
{
    case InHouse = 'perbaiki_sendiri';
    case Vendor = 'pihak_ketiga';
    case Procurement = 'pengadaan';

    public function getLabel(): string
    {
        return match ($this) {
            self::InHouse => 'Perbaiki sendiri',
            self::Vendor => 'Kirim ke pihak ketiga',
            self::Procurement => 'Pengadaan / ganti baru',
        };
    }

    public function workingStatus(): RepairTicketStatus
    {
        return match ($this) {
            self::InHouse => RepairTicketStatus::InProgress,
            self::Vendor => RepairTicketStatus::AtVendor,
            self::Procurement => RepairTicketStatus::AwaitingProcurement,
        };
    }
}
