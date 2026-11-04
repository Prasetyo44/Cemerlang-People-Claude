<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

/**
 * Asal data kunjungan customer.
 */
enum GuestVisitSource: string implements HasLabel
{
    case WebForm = 'form_web';
    case Internal = 'internal';

    public function getLabel(): string
    {
        return match ($this) {
            self::WebForm => 'Form website',
            self::Internal => 'Dicatat HRD/IT',
        };
    }
}
