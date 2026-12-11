<?php

namespace App\Filament\Resources\SafetyIncidents\Pages;

use App\Filament\Resources\SafetyIncidents\SafetyIncidentResource;
use Filament\Resources\Pages\ViewRecord;

class ViewSafetyIncident extends ViewRecord
{
    protected static string $resource = SafetyIncidentResource::class;

    public function getTitle(): string
    {
        return 'Laporan K3 '.$this->getRecord()->code;
    }

    protected function getHeaderActions(): array
    {
        return SafetyIncidentResource::workflowActions();
    }
}
