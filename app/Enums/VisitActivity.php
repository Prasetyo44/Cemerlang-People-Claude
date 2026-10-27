<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

/**
 * Kegiatan Sales Retail saat kunjungan toko. Boleh lebih dari satu dalam satu kunjungan.
 */
enum VisitActivity: string implements HasLabel
{
    case Collection = 'penagihan';
    case Order = 'orderan';
    case Complaint = 'komplain';
    case NewStoreFollowUp = 'follow_up_toko_baru';
    case StoreRegistration = 'registrasi_toko_baru';
    case InvoiceExchange = 'tukar_faktur';

    public function getLabel(): string
    {
        return match ($this) {
            self::Collection => 'Penagihan',
            self::Order => 'Orderan',
            self::Complaint => 'Penanganan komplain',
            self::NewStoreFollowUp => 'Follow up toko baru',
            self::StoreRegistration => 'Registrasi toko baru',
            self::InvoiceExchange => 'Tukar faktur',
        };
    }
}
