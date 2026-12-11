<?php

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

/**
 * Rekomendasi atasan dan keputusan Direksi atas evaluasi masa percobaan / akhir kontrak.
 */
enum EvaluationOutcome: string implements HasColor, HasLabel
{
    case Pass = 'lulus';
    case ExtendProbation = 'perpanjang_percobaan';
    case RenewContract = 'perpanjang_kontrak';
    case MakePermanent = 'angkat_tetap';
    case End = 'tidak_lanjut';

    public function getLabel(): string
    {
        return match ($this) {
            self::Pass => 'Lulus masa percobaan',
            self::ExtendProbation => 'Perpanjang masa percobaan',
            self::RenewContract => 'Perpanjang kontrak',
            self::MakePermanent => 'Angkat karyawan tetap',
            self::End => 'Tidak dilanjutkan',
        };
    }

    public function getColor(): string
    {
        return match ($this) {
            self::Pass, self::MakePermanent => 'success',
            self::ExtendProbation, self::RenewContract => 'warning',
            self::End => 'danger',
        };
    }

    public function needsMonths(): bool
    {
        return in_array($this, [self::ExtendProbation, self::RenewContract], true);
    }
}
