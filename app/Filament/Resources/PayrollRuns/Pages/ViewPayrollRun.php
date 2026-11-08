<?php

namespace App\Filament\Resources\PayrollRuns\Pages;

use App\Filament\Actions\PayrollActions;
use App\Filament\Resources\PayrollRuns\PayrollRunResource;
use Filament\Resources\Pages\ViewRecord;

class ViewPayrollRun extends ViewRecord
{
    protected static string $resource = PayrollRunResource::class;

    protected function getHeaderActions(): array
    {
        return [
            PayrollActions::holidayBonus(),
            PayrollActions::regenerate(),
            PayrollActions::finalize(),
            PayrollActions::reopen(),
            PayrollActions::markPaid(),
            PayrollActions::download(),
            PayrollActions::bpjsReport(),
        ];
    }
}
