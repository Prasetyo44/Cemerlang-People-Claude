<?php

namespace App\Filament\Resources\StationeryRequests\Pages;

use App\Filament\Resources\StationeryRequests\StationeryRequestResource;
use Filament\Resources\Pages\ViewRecord;

class ViewStationeryRequest extends ViewRecord
{
    protected static string $resource = StationeryRequestResource::class;

    public function getTitle(): string
    {
        return 'Bon ATK '.$this->getRecord()->code;
    }

    protected function getHeaderActions(): array
    {
        return StationeryRequestResource::workflowActions();
    }
}
