<?php

namespace App\Filament\Resources\OvertimeRequests\Pages;

use App\Filament\Actions\DecisionActions;
use App\Filament\Actions\OvertimeActions;
use App\Filament\Resources\OvertimeRequests\OvertimeRequestResource;
use App\Models\OvertimeRequest;
use Filament\Resources\Pages\ViewRecord;

class ViewOvertimeRequest extends ViewRecord
{
    protected static string $resource = OvertimeRequestResource::class;

    protected function getHeaderActions(): array
    {
        $currentStep = fn (OvertimeRequest $record) => $record->refresh()->load('approvalSteps')->currentStep();

        return [
            DecisionActions::approve($currentStep),
            DecisionActions::reject($currentStep),
            OvertimeActions::recordResult(),
            OvertimeActions::cancel(),
        ];
    }
}
