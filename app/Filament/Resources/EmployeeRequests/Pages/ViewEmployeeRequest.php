<?php

namespace App\Filament\Resources\EmployeeRequests\Pages;

use App\Filament\Actions\DecisionActions;
use App\Filament\Resources\EmployeeRequests\EmployeeRequestResource;
use App\Models\EmployeeRequest;
use Filament\Resources\Pages\ViewRecord;

class ViewEmployeeRequest extends ViewRecord
{
    protected static string $resource = EmployeeRequestResource::class;

    protected function getHeaderActions(): array
    {
        $currentStep = fn (EmployeeRequest $record) => $record->refresh()->load('approvalSteps')->currentStep();

        return [
            DecisionActions::approve($currentStep),
            DecisionActions::reject($currentStep),
            DecisionActions::cancel(),
        ];
    }
}
