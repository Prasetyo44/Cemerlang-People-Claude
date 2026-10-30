<?php

namespace App\Filament\Resources\InventoryItems\Pages;

use App\Filament\Resources\InventoryItems\InventoryItemResource;
use App\Filament\Resources\InventoryLoans\InventoryLoanResource;
use App\Models\InventoryItem;
use App\Policies\InventoryItemPolicy;
use Filament\Actions\EditAction;
use Filament\Resources\Pages\ViewRecord;

class ViewInventoryItem extends ViewRecord
{
    protected static string $resource = InventoryItemResource::class;

    public function getTitle(): string
    {
        return $this->getRecord()->name;
    }

    protected function getHeaderActions(): array
    {
        return [
            InventoryLoanResource::createAction('lend')->label('Pinjamkan')
                ->visible(fn (InventoryItem $record): bool => InventoryItemPolicy::managesDepartment(auth()->user(), $record->department_id) && $record->isLendable() && $record->availableQuantity() > 0)
                ->fillForm(fn (InventoryItem $record): array => ['inventory_item_id' => $record->id, 'quantity' => 1, 'start_date' => today()->toDateString()]),
            EditAction::make()->modalWidth('5xl')->mutateDataUsing(fn (array $data, InventoryItem $record): array => InventoryItemResource::guardDepartment($data, $record)),
            InventoryItemResource::archiveAction(),
        ];
    }
}
