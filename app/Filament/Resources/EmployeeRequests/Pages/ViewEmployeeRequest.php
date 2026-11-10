<?php

namespace App\Filament\Resources\EmployeeRequests\Pages;

use App\Filament\Actions\DecisionActions;
use App\Filament\Pages\DailyWorkerRecap;
use App\Filament\Resources\EmployeeRequests\EmployeeRequestResource;
use App\Models\EmployeeRequest;
use App\Services\DailyWorkerPay;
use Filament\Actions\Action;
use Filament\Resources\Pages\ViewRecord;
use Filament\Support\Icons\Heroicon;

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
            DailyWorkerRecap::decision(fn (): EmployeeRequest => $this->getRecord())
                ->size('md')
                ->visible(fn (EmployeeRequest $record): bool => auth()->user()->isHrd() && app(DailyWorkerPay::class)->needsDecision($record)),
            Action::make('print')->label('Cetak')->icon(Heroicon::OutlinedPrinter)->color('gray')
                ->url(fn (EmployeeRequest $record): string => route('employee-requests.print', $record), shouldOpenInNewTab: true),
        ];
    }
}
