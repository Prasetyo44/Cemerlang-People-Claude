<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

/**
 * Tujuan kunjungan teknisi, sesuai kotak centang di formulir kertas.
 */
enum TechnicianVisitPurpose: string implements HasLabel
{
    case Trial = 'trial';
    case Supervision = 'supervisi';
    case Survey = 'survey';
    case MockUp = 'mock_up';
    case Complaint = 'komplain';

    public function getLabel(): string
    {
        return match ($this) {
            self::Trial => 'Trial',
            self::Supervision => 'Supervisi',
            self::Survey => 'Survey',
            self::MockUp => 'Mock Up',
            self::Complaint => 'Penanganan Complain',
        };
    }
}
