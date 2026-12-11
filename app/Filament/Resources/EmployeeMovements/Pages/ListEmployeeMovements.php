<?php

namespace App\Filament\Resources\EmployeeMovements\Pages;

use App\Filament\Resources\EmployeeMovements\EmployeeMovementResource;
use Filament\Resources\Pages\ListRecords;

class ListEmployeeMovements extends ListRecords
{
    protected static string $resource = EmployeeMovementResource::class;

    protected function getHeaderActions(): array
    {
        return [
            EmployeeMovementResource::proposeAction(),
        ];
    }
}
