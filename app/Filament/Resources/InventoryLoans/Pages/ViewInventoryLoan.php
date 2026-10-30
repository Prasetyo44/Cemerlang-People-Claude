<?php

namespace App\Filament\Resources\InventoryLoans\Pages;

use App\Filament\Resources\InventoryLoans\InventoryLoanResource;
use Filament\Resources\Pages\ViewRecord;

class ViewInventoryLoan extends ViewRecord
{
    protected static string $resource = InventoryLoanResource::class;

    public function getTitle(): string
    {
        return 'Peminjaman '.$this->getRecord()->code;
    }

    protected function getHeaderActions(): array
    {
        return InventoryLoanResource::workflowActions();
    }
}
