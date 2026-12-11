<?php

namespace App\Filament\Resources\OvertimeRequests\Pages;

use App\Filament\Actions\DecisionActions;
use App\Filament\Actions\OvertimeActions;
use App\Filament\Resources\OvertimeRequests\OvertimeRequestResource;
use App\Models\OvertimeRequest;
use Filament\Actions\Action;
use Filament\Resources\Pages\ViewRecord;
use Filament\Support\Icons\Heroicon;

class ViewOvertimeRequest extends ViewRecord
{
    protected static string $resource = OvertimeRequestResource::class;

    protected function getHeaderActions(): array
    {
        $currentStep = fn (OvertimeRequest $record) => $record->refresh()->load('approvalSteps')->currentStep();

        return [
            DecisionActions::approve($currentStep),
            DecisionActions::reject($currentStep),
            OvertimeActions::approveAdditions(),
            OvertimeActions::rejectAdditions(),
            OvertimeActions::addParticipants(),
            OvertimeActions::recordResult(),
            OvertimeActions::cancel(),
            Action::make('print')->label('Cetak')->icon(Heroicon::OutlinedPrinter)->color('gray')
                ->url(fn (OvertimeRequest $record): string => route('overtime.print', $record), shouldOpenInNewTab: true),
        ];
    }
}
