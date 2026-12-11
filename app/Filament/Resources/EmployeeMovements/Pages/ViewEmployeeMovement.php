<?php

namespace App\Filament\Resources\EmployeeMovements\Pages;

use App\Filament\Resources\EmployeeMovements\EmployeeMovementResource;
use Filament\Resources\Pages\ViewRecord;

class ViewEmployeeMovement extends ViewRecord
{
    protected static string $resource = EmployeeMovementResource::class;

    public function getTitle(): string
    {
        $record = $this->getRecord();

        return $record->type->getLabel().' · '.$record->employee->name;
    }

    protected function getHeaderActions(): array
    {
        return EmployeeMovementResource::workflowActions();
    }
}
