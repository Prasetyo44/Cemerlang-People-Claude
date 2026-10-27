<?php

namespace App\Filament\Resources\Reimbursements\Pages;

use App\Filament\Actions\DecisionActions;
use App\Filament\Actions\ReimbursementActions;
use App\Filament\Resources\Reimbursements\ReimbursementResource;
use App\Models\Reimbursement;
use Filament\Actions\Action;
use Filament\Resources\Pages\ViewRecord;
use Filament\Support\Icons\Heroicon;

class ViewReimbursement extends ViewRecord
{
    protected static string $resource = ReimbursementResource::class;

    protected function getHeaderActions(): array
    {
        $currentStep = fn (Reimbursement $record) => $record->refresh()->load('approvalSteps')->currentStep();

        return [
            DecisionActions::approve($currentStep),
            DecisionActions::reject($currentStep),
            ReimbursementActions::markPaid(),
            ReimbursementActions::cancel(),
            Action::make('print')->label('Cetak')->icon(Heroicon::OutlinedPrinter)->color('gray')
                ->url(fn (Reimbursement $record): string => route('reimbursements.print', $record), shouldOpenInNewTab: true),
        ];
    }
}
