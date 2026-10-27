<?php

namespace App\Filament\Resources\CustomerVisits\Pages;

use App\Filament\Resources\CustomerVisits\CustomerVisitResource;
use App\Models\CustomerVisit;
use Filament\Actions\Action;
use Filament\Resources\Pages\ViewRecord;
use Filament\Support\Icons\Heroicon;

class ViewCustomerVisit extends ViewRecord
{
    protected static string $resource = CustomerVisitResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('map')->label('Buka di Google Maps')->icon(Heroicon::OutlinedMap)->color('gray')
                ->url(fn (CustomerVisit $record): string => $record->mapUrl(), shouldOpenInNewTab: true),
        ];
    }
}
