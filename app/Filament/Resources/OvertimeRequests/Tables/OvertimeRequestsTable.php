<?php

namespace App\Filament\Resources\OvertimeRequests\Tables;

use App\Enums\OvertimeTiming;
use App\Enums\RequestStatus;
use App\Models\OvertimeRequest;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\DatePicker;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class OvertimeRequestsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->defaultSort('work_date', 'desc')
            ->columns([
                TextColumn::make('code')->label('Nomor SPL')->searchable(),
                TextColumn::make('work_date')->label('Tanggal')->date('d M Y')->sortable()
                    ->description(fn (OvertimeRequest $record): string => $record->start_at->format('H:i').' - '.$record->end_at->format('H:i')),
                TextColumn::make('timing')->label('Jenis')->badge()->color('gray'),
                TextColumn::make('requester.name')->label('Pemohon')->searchable()
                    ->description(fn (OvertimeRequest $record): string => $record->department?->name ?? ''),
                TextColumn::make('participants_count')->label('Peserta')->suffix(' orang'),
                TextColumn::make('work_description')->label('Pekerjaan')->limit(40)->wrap(),
                TextColumn::make('status')->label('Status')->badge(),
            ])
            ->filters([
                SelectFilter::make('status')->label('Status')->options(RequestStatus::class),
                SelectFilter::make('timing')->label('Jenis')->options(OvertimeTiming::class),
                Filter::make('period')
                    ->schema([
                        DatePicker::make('from')->label('Dari tanggal'),
                        DatePicker::make('until')->label('Sampai tanggal'),
                    ])
                    ->query(fn (Builder $query, array $data): Builder => $query
                        ->when($data['from'] ?? null, fn (Builder $query, string $date) => $query->whereDate('work_date', '>=', $date))
                        ->when($data['until'] ?? null, fn (Builder $query, string $date) => $query->whereDate('work_date', '<=', $date))),
            ])
            ->recordActions([
                ViewAction::make(),
            ]);
    }
}
