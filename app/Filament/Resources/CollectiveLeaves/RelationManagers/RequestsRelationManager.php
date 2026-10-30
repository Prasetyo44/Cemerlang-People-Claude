<?php

namespace App\Filament\Resources\CollectiveLeaves\RelationManagers;

use App\Filament\Resources\EmployeeRequests\EmployeeRequestResource;
use App\Models\EmployeeRequest;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

class RequestsRelationManager extends RelationManager
{
    protected static string $relationship = 'requests';

    protected static ?string $title = 'Karyawan yang dipotong cutinya';

    public function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn ($query) => $query->with('employee.department'))
            ->defaultSort('start_date')
            ->paginated([25, 50, 100, 'all'])
            ->columns([
                TextColumn::make('employee.name')->label('Karyawan')->weight('medium')->searchable()
                    ->description(fn (EmployeeRequest $record): string => $record->employee->nik.' · '.($record->employee->department?->name ?? '')),
                TextColumn::make('start_date')->label('Tanggal')->date('l, j M Y')->sortable(),
                TextColumn::make('code')->label('No. cuti'),
                TextColumn::make('status')->label('Status')->badge(),
            ])
            ->recordUrl(fn (EmployeeRequest $record): string => EmployeeRequestResource::getUrl('view', ['record' => $record]));
    }
}
