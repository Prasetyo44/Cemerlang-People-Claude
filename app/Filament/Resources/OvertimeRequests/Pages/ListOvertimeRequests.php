<?php

namespace App\Filament\Resources\OvertimeRequests\Pages;

use App\Filament\Actions\OvertimeActions;
use App\Filament\Resources\OvertimeRequests\OvertimeRequestResource;
use Filament\Resources\Pages\ListRecords;

class ListOvertimeRequests extends ListRecords
{
    protected static string $resource = OvertimeRequestResource::class;

    protected function getHeaderActions(): array
    {
        return [
            OvertimeActions::submit(),
        ];
    }
}
