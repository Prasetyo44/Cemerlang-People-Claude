<?php

namespace App\Filament\Resources\SecurityHandovers\Pages;

use App\Filament\Resources\SecurityHandovers\SecurityHandoverResource;
use App\Models\SecurityHandover;
use Filament\Resources\Pages\ViewRecord;

class ViewSecurityHandover extends ViewRecord
{
    protected static string $resource = SecurityHandoverResource::class;

    public function getTitle(): string
    {
        /** @var SecurityHandover $record */
        $record = $this->getRecord();

        return 'Buku jaga '.$record->shift_name.' · '.$record->work_date->translatedFormat('j M Y');
    }

    protected function getHeaderActions(): array
    {
        return [
            SecurityHandoverResource::acknowledgeAction(),
            SecurityHandoverResource::itemsAction(),
            SecurityHandoverResource::addEntryAction(),
            SecurityHandoverResource::handOverAction(),
            SecurityHandoverResource::receiveAction(),
        ];
    }
}
