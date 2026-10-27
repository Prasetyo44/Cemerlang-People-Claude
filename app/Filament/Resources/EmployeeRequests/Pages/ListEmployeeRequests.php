<?php

namespace App\Filament\Resources\EmployeeRequests\Pages;

use App\Filament\Actions\SubmitRequestActions;
use App\Filament\Resources\EmployeeRequests\EmployeeRequestResource;
use Filament\Resources\Pages\ListRecords;

class ListEmployeeRequests extends ListRecords
{
    protected static string $resource = EmployeeRequestResource::class;

    protected function getHeaderActions(): array
    {
        return [
            SubmitRequestActions::absence(),
            SubmitRequestActions::correction(),
        ];
    }
}
