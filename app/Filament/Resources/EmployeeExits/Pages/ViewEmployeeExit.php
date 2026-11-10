<?php

namespace App\Filament\Resources\EmployeeExits\Pages;

use App\Filament\Resources\EmployeeExits\EmployeeExitResource;
use Filament\Resources\Pages\ViewRecord;

class ViewEmployeeExit extends ViewRecord
{
    protected static string $resource = EmployeeExitResource::class;

    public function getTitle(): string
    {
        return $this->getRecord()->employee->name;
    }

    protected function getHeaderActions(): array
    {
        return EmployeeExitResource::workflowActions();
    }
}
