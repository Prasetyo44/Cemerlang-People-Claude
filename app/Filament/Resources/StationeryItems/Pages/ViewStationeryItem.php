<?php

namespace App\Filament\Resources\StationeryItems\Pages;

use App\Filament\Resources\StationeryItems\StationeryItemResource;
use Filament\Actions\EditAction;
use Filament\Resources\Pages\ViewRecord;

class ViewStationeryItem extends ViewRecord
{
    protected static string $resource = StationeryItemResource::class;

    public function getTitle(): string
    {
        return $this->getRecord()->name;
    }

    protected function getHeaderActions(): array
    {
        return [
            StationeryItemResource::adjustAction(),
            EditAction::make(),
        ];
    }
}
