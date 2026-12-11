<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

enum SuggestionCategory: string implements HasLabel
{
    case Suggestion = 'saran';
    case Idea = 'ide';
    case Complaint = 'keluhan';
    case Facility = 'fasilitas';
    case Other = 'lainnya';

    public function getLabel(): string
    {
        return match ($this) {
            self::Suggestion => 'Saran perbaikan',
            self::Idea => 'Ide / usulan baru',
            self::Complaint => 'Keluhan',
            self::Facility => 'Fasilitas & lingkungan kerja',
            self::Other => 'Lainnya',
        };
    }
}
