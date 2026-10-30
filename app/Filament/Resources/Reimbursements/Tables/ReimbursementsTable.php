<?php

namespace App\Filament\Resources\Reimbursements\Tables;

use App\Enums\PaymentStatus;
use App\Enums\RequestStatus;
use App\Filament\Actions\ReimbursementActions;
use App\Models\Reimbursement;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\DatePicker;
use Filament\Tables\Columns\Summarizers\Sum;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class ReimbursementsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->defaultSort('created_at', 'desc')
            ->columns([
                TextColumn::make('code')->label('Nomor')->searchable(),
                TextColumn::make('created_at')->label('Diajukan')->date('d M Y')->sortable(),
                TextColumn::make('employee.name')->label('Pemohon')->searchable()
                    ->description(fn (Reimbursement $record): string => $record->employee->department?->name ?? ''),
                TextColumn::make('purpose')->label('Kebutuhan')->limit(40)->wrap()
                    ->description(fn (Reimbursement $record): string => $record->items_count.' nota'),
                TextColumn::make('total_amount')->label('Total')->money('IDR', locale: 'id', decimalPlaces: 0)->sortable()
                    ->summarize(Sum::make()->label('Total')->money('IDR', locale: 'id', decimalPlaces: 0)),
                TextColumn::make('status')->label('Persetujuan')->badge(),
                TextColumn::make('payment_status')->label('Pencairan')->badge()->placeholder('-'),
            ])
            ->filters([
                SelectFilter::make('status')->label('Persetujuan')->options(RequestStatus::class),
                SelectFilter::make('payment_status')->label('Pencairan')->options(PaymentStatus::class),
                Filter::make('period')
                    ->schema([
                        DatePicker::make('from')->label('Diajukan dari'),
                        DatePicker::make('until')->label('Sampai'),
                    ])
                    ->query(fn (Builder $query, array $data): Builder => $query
                        ->when($data['from'] ?? null, fn (Builder $query, string $date) => $query->whereDate('created_at', '>=', $date))
                        ->when($data['until'] ?? null, fn (Builder $query, string $date) => $query->whereDate('created_at', '<=', $date))),
            ])
            ->recordActions([
                ViewAction::make(),
            ])
            ->toolbarActions([
                ReimbursementActions::bulkMarkPaid(),
            ]);
    }
}
