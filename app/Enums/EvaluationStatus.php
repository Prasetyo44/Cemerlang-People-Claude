<?php

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

/**
 * Tahap evaluasi: menunggu penilaian atasan, menunggu keputusan Direksi, sudah diputuskan, atau dibatalkan.
 */
enum EvaluationStatus: string implements HasColor, HasLabel
{
    case AwaitingSupervisor = 'menunggu_atasan';
    case AwaitingDecision = 'menunggu_keputusan';
    case Decided = 'diputuskan';
    case Cancelled = 'dibatalkan';

    public function getLabel(): string
    {
        return match ($this) {
            self::AwaitingSupervisor => 'Menunggu penilaian atasan',
            self::AwaitingDecision => 'Menunggu keputusan Direksi',
            self::Decided => 'Sudah diputuskan',
            self::Cancelled => 'Dibatalkan',
        };
    }

    public function getColor(): string
    {
        return match ($this) {
            self::AwaitingSupervisor, self::AwaitingDecision => 'warning',
            self::Decided => 'success',
            self::Cancelled => 'gray',
        };
    }
}
