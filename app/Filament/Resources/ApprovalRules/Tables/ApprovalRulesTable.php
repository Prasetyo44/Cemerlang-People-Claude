<?php

namespace App\Filament\Resources\ApprovalRules\Tables;

use App\Enums\RequestKind;
use App\Models\ApprovalRule;
use Filament\Actions\EditAction;
use Filament\Actions\ViewAction;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;

class ApprovalRulesTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn ($query) => $query->with(['department', 'steps']))
            ->defaultSort('request_kind')
            ->columns([
                TextColumn::make('name')->label('Aturan')->searchable(),
                TextColumn::make('request_kind')->label('Jenis')->badge(),
                TextColumn::make('department.name')->label('Departemen')->placeholder('Semua'),
                TextColumn::make('flow')->label('Alur')
                    ->state(fn (ApprovalRule $record): string => $record->steps->isEmpty() ? 'Langsung disetujui' : 'Pemohon → '.$record->steps->pluck('label')->implode(' → ')),
                TextColumn::make('priority')->label('Prioritas')->sortable()->toggleable(isToggledHiddenByDefault: true),
                IconColumn::make('is_active')->label('Aktif')->boolean(),
            ])
            ->filters([
                SelectFilter::make('request_kind')->label('Jenis pengajuan')->options(RequestKind::class),
            ])
            ->recordActions([
                ViewAction::make(),
                EditAction::make(),
            ]);
    }
}
