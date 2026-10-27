<?php

namespace App\Filament\Resources\EmployeeRequests\Tables;

use App\Enums\RequestKind;
use App\Enums\RequestStatus;
use App\Models\EmployeeRequest;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\DatePicker;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class EmployeeRequestsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->defaultSort('created_at', 'desc')
            ->columns([
                TextColumn::make('code')->label('Nomor')->searchable()->copyable(),
                TextColumn::make('employee.name')->label('Karyawan')->searchable()->description(fn (EmployeeRequest $record): string => $record->employee->nik),
                TextColumn::make('kind')->label('Jenis')->badge()->color('gray')
                    ->description(fn (EmployeeRequest $record): ?string => $record->leaveType?->name),
                TextColumn::make('start_date')->label('Tanggal')->date('d M Y')->sortable()
                    ->description(fn (EmployeeRequest $record): ?string => $record->end_date->equalTo($record->start_date) ? null : 's/d '.$record->end_date->translatedFormat('d M Y')),
                TextColumn::make('days')->label('Hari')->numeric(1),
                TextColumn::make('status')->label('Status')->badge()
                    ->description(fn (EmployeeRequest $record): ?string => $record->currentStep() === null ? null : 'Di '.$record->currentStep()->describeApprover()),
                TextColumn::make('created_at')->label('Diajukan')->since()->sortable(),
            ])
            ->filters([
                SelectFilter::make('status')->label('Status')->options(RequestStatus::class),
                SelectFilter::make('kind')->label('Jenis')->options(collect(RequestKind::absenceKinds())->mapWithKeys(fn (RequestKind $kind): array => [$kind->value => $kind->getLabel()])),
                SelectFilter::make('employee')->label('Karyawan')->relationship('employee', 'name')->searchable(),
                Filter::make('period')
                    ->schema([
                        DatePicker::make('from')->label('Dari tanggal'),
                        DatePicker::make('until')->label('Sampai tanggal'),
                    ])
                    ->query(fn (Builder $query, array $data): Builder => $query
                        ->when($data['from'] ?? null, fn (Builder $query, $date) => $query->whereDate('end_date', '>=', $date))
                        ->when($data['until'] ?? null, fn (Builder $query, $date) => $query->whereDate('start_date', '<=', $date))),
            ])
            ->recordActions([
                ViewAction::make(),
            ]);
    }
}
