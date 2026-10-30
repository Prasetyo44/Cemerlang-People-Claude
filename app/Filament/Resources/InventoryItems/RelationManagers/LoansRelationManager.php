<?php

namespace App\Filament\Resources\InventoryItems\RelationManagers;

use App\Filament\Resources\InventoryLoans\InventoryLoanResource;
use App\Models\InventoryLoan;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables\Table;

class LoansRelationManager extends RelationManager
{
    protected static string $relationship = 'loans';

    protected static ?string $title = 'Riwayat peminjaman';

    public function table(Table $table): Table
    {
        return InventoryLoanResource::table($table)
            ->modifyQueryUsing(fn ($query) => $query->with(['item', 'borrower']))
            ->recordUrl(fn (InventoryLoan $record): string => InventoryLoanResource::getUrl('view', ['record' => $record]))
            ->headerActions([]);
    }
}
