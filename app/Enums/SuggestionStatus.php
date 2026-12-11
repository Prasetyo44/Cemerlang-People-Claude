<?php

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

enum SuggestionStatus: string implements HasColor, HasLabel
{
    case New = 'baru';
    case Reviewing = 'ditinjau';
    case InProgress = 'ditindaklanjuti';
    case Done = 'selesai';
    case Declined = 'tidak_dilanjutkan';

    public function getLabel(): string
    {
        return match ($this) {
            self::New => 'Baru',
            self::Reviewing => 'Sedang ditinjau',
            self::InProgress => 'Sedang ditindaklanjuti',
            self::Done => 'Selesai',
            self::Declined => 'Tidak dilanjutkan',
        };
    }

    public function getColor(): string
    {
        return match ($this) {
            self::New => 'info',
            self::Reviewing, self::InProgress => 'warning',
            self::Done => 'success',
            self::Declined => 'gray',
        };
    }
}
