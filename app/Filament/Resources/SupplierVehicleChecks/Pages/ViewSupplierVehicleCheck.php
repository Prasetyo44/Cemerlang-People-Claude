<?php

namespace App\Filament\Resources\SupplierVehicleChecks\Pages;

use App\Filament\Resources\SupplierVehicleChecks\SupplierVehicleCheckResource;
use Filament\Resources\Pages\ViewRecord;

class ViewSupplierVehicleCheck extends ViewRecord
{
    protected static string $resource = SupplierVehicleCheckResource::class;

    protected function getHeaderActions(): array
    {
        return [SupplierVehicleCheckResource::departAction()];
    }
}
