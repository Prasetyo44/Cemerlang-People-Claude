<?php

namespace App\Filament\Resources\SecurityAttendances\Pages;

use App\Filament\Resources\SecurityAttendances\SecurityAttendanceResource;
use Filament\Resources\Pages\ManageRecords;
use Filament\Support\Icons\Heroicon;

class ManageSecurityAttendances extends ManageRecords
{
    protected static string $resource = SecurityAttendanceResource::class;

    protected ?string $subheading = 'Satu baris = satu giliran jaga. Shift malam tercatat utuh walau melewati tengah malam.';

    protected function getHeaderActions(): array
    {
        return [
            SecurityAttendanceResource::manualAction('create')->label('Catat manual')->icon(Heroicon::OutlinedPlus),
        ];
    }
}
