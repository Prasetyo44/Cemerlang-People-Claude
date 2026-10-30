<?php

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

/**
 * Alur peminjaman inventaris: diajukan, disetujui pejabat, diserahkan, diterima peminjam, lalu dikembalikan.
 */
enum LoanStatus: string implements HasColor, HasLabel
{
    case Pending = 'menunggu_persetujuan';
    case Approved = 'disetujui';
    case AwaitingReceipt = 'menunggu_penerimaan';
    case OnLoan = 'dipinjam';
    case Returned = 'selesai';
    case Rejected = 'ditolak';
    case Cancelled = 'dibatalkan';

    public function getLabel(): string
    {
        return match ($this) {
            self::Pending => 'Menunggu persetujuan',
            self::Approved => 'Disetujui, belum diserahkan',
            self::AwaitingReceipt => 'Menunggu tanda terima',
            self::OnLoan => 'Sedang dipinjam',
            self::Returned => 'Sudah kembali',
            self::Rejected => 'Ditolak',
            self::Cancelled => 'Dibatalkan',
        };
    }

    public function getColor(): string
    {
        return match ($this) {
            self::Pending, self::Approved => 'warning',
            self::AwaitingReceipt, self::OnLoan => 'info',
            self::Returned => 'success',
            self::Rejected => 'danger',
            self::Cancelled => 'gray',
        };
    }

    /**
     * Status yang memesan stok barang (belum kembali).
     *
     * @return list<self>
     */
    public static function reserving(): array
    {
        return [self::Approved, self::AwaitingReceipt, self::OnLoan];
    }

    /**
     * @return list<self>
     */
    public static function open(): array
    {
        return [self::Pending, ...self::reserving()];
    }
}
