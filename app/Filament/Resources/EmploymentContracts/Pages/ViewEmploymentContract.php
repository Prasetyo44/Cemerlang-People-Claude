<?php

namespace App\Filament\Resources\EmploymentContracts\Pages;

use App\Filament\Resources\EmploymentContracts\EmploymentContractResource;
use Filament\Resources\Pages\ViewRecord;

class ViewEmploymentContract extends ViewRecord
{
    protected static string $resource = EmploymentContractResource::class;

    public function getTitle(): string
    {
        return 'Kontrak '.$this->getRecord()->code;
    }

    protected function getHeaderActions(): array
    {
        return EmploymentContractResource::workflowActions();
    }
}
