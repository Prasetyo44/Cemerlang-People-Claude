<?php

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

/**
 * Alur purchase nonbahan baku: disetujui Kepala → disetujui GM/Direksi → diproses HRD/GA →
 * dipesan (PO) → barang diterima → selesai (invoice dicocokkan).
 */
enum PurchaseStatus: string implements HasColor, HasLabel
{
    case AwaitingSupervisor = 'menunggu_atasan';
    case AwaitingDirector = 'menunggu_direksi';
    case Approved = 'disetujui';
    case Processing = 'diproses';
    case Ordered = 'dipesan';
    case Received = 'diterima';
    case Completed = 'selesai';
    case Rejected = 'ditolak';
    case Cancelled = 'dibatalkan';

    public function getLabel(): string
    {
        return match ($this) {
            self::AwaitingSupervisor => 'Menunggu persetujuan Kepala',
            self::AwaitingDirector => 'Menunggu GM/Direksi',
            self::Approved => 'Disetujui, belum diproses',
            self::Processing => 'Diproses',
            self::Ordered => 'Dipesan',
            self::Received => 'Barang diterima',
            self::Completed => 'Selesai',
            self::Rejected => 'Ditolak',
            self::Cancelled => 'Dibatalkan',
        };
    }

    public function getColor(): string
    {
        return match ($this) {
            self::AwaitingSupervisor, self::AwaitingDirector => 'warning',
            self::Approved, self::Processing, self::Ordered, self::Received => 'info',
            self::Completed => 'success',
            self::Rejected => 'danger',
            self::Cancelled => 'gray',
        };
    }

    /**
     * @return list<self>
     */
    public static function awaitingApproval(): array
    {
        return [self::AwaitingSupervisor, self::AwaitingDirector];
    }

    /**
     * Sudah disetujui dan sedang ditindaklanjuti HRD/GA.
     *
     * @return list<self>
     */
    public static function inProcurement(): array
    {
        return [self::Approved, self::Processing, self::Ordered, self::Received];
    }

    /**
     * Tahap tindak lanjut berikutnya setelah status ini.
     */
    public function nextProcurementStep(): ?self
    {
        return match ($this) {
            self::Approved => self::Processing,
            self::Processing => self::Ordered,
            self::Ordered => self::Received,
            self::Received => self::Completed,
            default => null,
        };
    }
}
