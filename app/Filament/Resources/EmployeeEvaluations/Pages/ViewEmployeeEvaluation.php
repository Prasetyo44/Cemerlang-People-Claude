<?php

namespace App\Filament\Resources\EmployeeEvaluations\Pages;

use App\Filament\Resources\EmployeeEvaluations\EmployeeEvaluationResource;
use Filament\Resources\Pages\ViewRecord;

class ViewEmployeeEvaluation extends ViewRecord
{
    protected static string $resource = EmployeeEvaluationResource::class;

    public function getTitle(): string
    {
        $record = $this->getRecord();

        return 'Evaluasi · '.$record->employee->name;
    }

    protected function getHeaderActions(): array
    {
        return EmployeeEvaluationResource::workflowActions();
    }
}
