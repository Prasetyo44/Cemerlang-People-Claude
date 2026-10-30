<?php

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

/**
 * Tahap kandidat, sama dengan aplikasi lama: Lamaran → Screening → Interview → Offering → Diterima, atau Ditolak.
 */
enum CandidateStage: string implements HasColor, HasLabel
{
    case Applied = 'lamaran';
    case Screening = 'screening';
    case Interview = 'interview';
    case Offering = 'offering';
    case Hired = 'diterima';
    case Rejected = 'ditolak';

    public function getLabel(): string
    {
        return match ($this) {
            self::Applied => 'Lamaran',
            self::Screening => 'Screening',
            self::Interview => 'Interview',
            self::Offering => 'Offering',
            self::Hired => 'Diterima',
            self::Rejected => 'Ditolak',
        };
    }

    public function getColor(): string
    {
        return match ($this) {
            self::Applied => 'gray',
            self::Screening, self::Interview => 'info',
            self::Offering => 'warning',
            self::Hired => 'success',
            self::Rejected => 'danger',
        };
    }

    public function isClosed(): bool
    {
        return in_array($this, [self::Hired, self::Rejected], true);
    }
}
