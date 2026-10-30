<?php

namespace App\Filament\Resources\StationeryRequests\Pages;

use App\Filament\Resources\StationeryRequests\StationeryRequestResource;
use Filament\Resources\Pages\ListRecords;

class ListStationeryRequests extends ListRecords
{
    protected static string $resource = StationeryRequestResource::class;

    protected function getHeaderActions(): array
    {
        return [
            StationeryRequestResource::submitAction(),
        ];
    }
}
