<?php

namespace App\Filament\Resources\EmployeeBiodata\Pages;

use App\Filament\Resources\EmployeeBiodata\EmployeeBiodataResource;
use Filament\Resources\Pages\ViewRecord;

class ViewEmployeeBiodata extends ViewRecord
{
    protected static string $resource = EmployeeBiodataResource::class;

    protected function getHeaderActions(): array
    {
        return [
            EmployeeBiodataResource::verifyAction(),
            EmployeeBiodataResource::requestRevisionAction(),
            EmployeeBiodataResource::rejectRegistrationAction(),
        ];
    }
}
