<?php

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

/**
 * Tahap laporan K3: baru dilaporkan, sedang ditindaklanjuti petugas K3/HRD, selesai.
 */
enum IncidentStatus: string implements HasColor, HasLabel
{
    case Reported = 'dilaporkan';
    case InProgress = 'ditindaklanjuti';
    case Closed = 'selesai';

    public function getLabel(): string
    {
        return match ($this) {
            self::Reported => 'Baru dilaporkan',
            self::InProgress => 'Ditindaklanjuti',
            self::Closed => 'Selesai',
        };
    }

    public function getColor(): string
    {
        return match ($this) {
            self::Reported => 'danger',
            self::InProgress => 'warning',
            self::Closed => 'success',
        };
    }
}
