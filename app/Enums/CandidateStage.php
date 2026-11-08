<?php

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

/**
 * Tahap kandidat: Lamaran → Seleksi berkas → Tes → Wawancara → Penawaran → Diterima, atau Ditolak.
 * Nilai lama (screening, interview, offering) dipertahankan agar data yang sudah ada tetap terbaca.
 */
enum CandidateStage: string implements HasColor, HasLabel
{
    case Applied = 'lamaran';
    case Screening = 'screening';
    case Test = 'tes';
    case Interview = 'interview';
    case Offering = 'offering';
    case Hired = 'diterima';
    case Rejected = 'ditolak';

    public function getLabel(): string
    {
        return match ($this) {
            self::Applied => 'Lamaran masuk',
            self::Screening => 'Seleksi berkas',
            self::Test => 'Tes',
            self::Interview => 'Wawancara',
            self::Offering => 'Penawaran kerja',
            self::Hired => 'Diterima',
            self::Rejected => 'Ditolak',
        };
    }

    public function getColor(): string
    {
        return match ($this) {
            self::Applied => 'gray',
            self::Screening, self::Test, self::Interview => 'info',
            self::Offering => 'warning',
            self::Hired => 'success',
            self::Rejected => 'danger',
        };
    }

    public function isClosed(): bool
    {
        return in_array($this, [self::Hired, self::Rejected], true);
    }

    /**
     * Tahap yang punya jadwal (tes atau wawancara).
     */
    public function needsSchedule(): bool
    {
        return in_array($this, [self::Test, self::Interview], true);
    }
}
