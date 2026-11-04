<?php

namespace App\Filament\Resources\TechnicianReports\Tables;

use App\Enums\TechnicianReportForm;
use App\Enums\TechnicianVisitPurpose;
use App\Filament\Resources\CustomerVisits\Tables\CustomerVisitsTable;
use App\Filament\Resources\TechnicianReports\TechnicianReportResource;
use App\Models\TechnicianReport;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class TechnicianReportsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->defaultSort('visit_date', 'desc')
            ->columns([
                TextColumn::make('visit_date')->label('Tanggal')->date('d M Y')->sortable(),
                TextColumn::make('form')->label('Formulir')->badge()
                    ->description(fn (TechnicianReport $record): string => $record->purposesLabel()),
                TextColumn::make('employee.name')->label('Teknisi')->searchable()
                    ->description(fn (TechnicianReport $record): string => $record->employee->department?->name ?? ''),
                TextColumn::make('customer_name')->label('Customer')->searchable()->wrap()
                    ->description(fn (TechnicianReport $record): string => (string) $record->contact_person),
                TextColumn::make('topic')->label('Topik')->wrap()->limit(60)->placeholder('-')->searchable(),
            ])
            ->filters([
                Filter::make('period')
                    ->schema([
                        Select::make('period')->label('Periode')
                            ->options([CustomerVisitsTable::PERIOD_WEEK => 'Mingguan (Senin–Minggu)', CustomerVisitsTable::PERIOD_MONTH => 'Bulanan', CustomerVisitsTable::PERIOD_YEAR => 'Tahunan']),
                        DatePicker::make('date')->label('Tanggal dalam periode'),
                    ])
                    ->query(function (Builder $query, array $data): Builder {
                        [$start, $end] = CustomerVisitsTable::periodRange($data['period'] ?? null, $data['date'] ?? null);

                        return $start === null ? $query : $query->whereBetween('visit_date', [$start->toDateString(), $end->toDateString()]);
                    })
                    ->indicateUsing(function (array $data): ?string {
                        [$start, $end] = CustomerVisitsTable::periodRange($data['period'] ?? null, $data['date'] ?? null);

                        return $start === null ? null : 'Periode '.$start->translatedFormat('d M Y').' – '.$end->translatedFormat('d M Y');
                    }),
                SelectFilter::make('form')->label('Formulir')->options(TechnicianReportForm::class),
                Filter::make('purpose')
                    ->schema([Select::make('purpose')->label('Tujuan kunjungan')->options(TechnicianVisitPurpose::class)])
                    ->query(fn (Builder $query, array $data): Builder => $query->when($data['purpose'] ?? null, fn (Builder $query, string $purpose) => $query->whereJsonContains('purposes', $purpose))),
                SelectFilter::make('employee_id')->label('Teknisi')
                    ->relationship('employee', 'name', fn (Builder $query) => $query->whereIn('id', TechnicianReportResource::getEloquentQuery()->select('employee_id')))
                    ->searchable()
                    ->preload(),
            ])
            ->recordActions([
                ViewAction::make(),
                TechnicianReportResource::printAction()->iconButton()->tooltip('Cetak / PDF'),
            ]);
    }
}
