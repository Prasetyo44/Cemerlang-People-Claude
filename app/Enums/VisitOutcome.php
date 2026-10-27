<?php

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

/**
 * Hasil kunjungan, sama dengan pilihan di aplikasi lama.
 */
enum VisitOutcome: string implements HasColor, HasLabel
{
    case Ordered = 'order';
    case NotOrdered = 'tidak_order';
    case RevisitNeeded = 'kunjungan_ulang';
    case TechnicalService = 'layanan_teknisi';
    case Done = 'selesai';
    case NeedsFollowUp = 'perlu_tindak_lanjut';
    case PicUnavailable = 'tidak_bertemu_pic';

    public function getLabel(): string
    {
        return match ($this) {
            self::Ordered => 'Order',
            self::NotOrdered => 'Tidak order',
            self::RevisitNeeded => 'Kunjungan ulang',
            self::TechnicalService => 'Layanan teknisi',
            self::Done => 'Selesai',
            self::NeedsFollowUp => 'Perlu tindak lanjut',
            self::PicUnavailable => 'Tidak bertemu PIC',
        };
    }

    public function getColor(): string
    {
        return match ($this) {
            self::Ordered, self::Done => 'success',
            self::RevisitNeeded, self::NeedsFollowUp => 'warning',
            self::NotOrdered, self::PicUnavailable => 'danger',
            self::TechnicalService => 'info',
        };
    }
}
