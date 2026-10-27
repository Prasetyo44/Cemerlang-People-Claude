<?php

namespace App\Filament\Resources\Reimbursements\Pages;

use App\Filament\Actions\ReimbursementActions;
use App\Filament\Resources\Reimbursements\ReimbursementResource;
use Filament\Resources\Pages\ListRecords;

class ListReimbursements extends ListRecords
{
    protected static string $resource = ReimbursementResource::class;

    protected function getHeaderActions(): array
    {
        return [
            ReimbursementActions::submit(),
        ];
    }
}
