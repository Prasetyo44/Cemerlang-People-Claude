<?php

namespace App\Filament\Resources\InventoryLoans\Pages;

use App\Filament\Resources\InventoryLoans\InventoryLoanResource;
use Filament\Resources\Pages\ListRecords;

class ListInventoryLoans extends ListRecords
{
    protected static string $resource = InventoryLoanResource::class;

    protected function getHeaderActions(): array
    {
        return [
            InventoryLoanResource::createAction()->visible(fn (): bool => auth()->user()->can('create', InventoryLoanResource::getModel())),
        ];
    }
}
