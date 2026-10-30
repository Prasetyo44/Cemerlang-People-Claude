<?php

namespace App\Filament\Resources\StationeryItems\RelationManagers;

use App\Filament\Resources\StationeryRequests\StationeryRequestResource;
use App\Models\StationeryMovement;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

class MovementsRelationManager extends RelationManager
{
    protected static string $relationship = 'movements';

    protected static ?string $title = 'Kartu stok';

    public function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn ($query) => $query->with(['user', 'request']))
            ->defaultSort('id', 'desc')
            ->columns([
                TextColumn::make('created_at')->label('Waktu')->dateTime('d M Y H:i'),
                TextColumn::make('delta')->label('Masuk / keluar')
                    ->formatStateUsing(fn (int $state): string => ($state > 0 ? '+' : '').$state)
                    ->color(fn (int $state): string => $state > 0 ? 'success' : 'danger'),
                TextColumn::make('balance')->label('Sisa'),
                TextColumn::make('reason')->label('Keterangan')->wrap()
                    ->url(fn (StationeryMovement $record): ?string => $record->request ? StationeryRequestResource::getUrl('view', ['record' => $record->request]) : null),
                TextColumn::make('user.name')->label('Oleh')->placeholder('-'),
            ]);
    }
}
