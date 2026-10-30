<?php

namespace App\Filament\Resources\Holidays;

use App\Filament\Resources\Holidays\Pages\ManageHolidays;
use App\Models\Holiday;
use BackedEnum;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use UnitEnum;

class HolidayResource extends Resource
{
    protected static ?string $model = Holiday::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedCalendarDays;

    protected static string|UnitEnum|null $navigationGroup = 'Absensi';

    protected static ?string $modelLabel = 'hari libur';

    protected static ?string $pluralModelLabel = 'Hari Libur';

    protected static ?string $slug = 'hari-libur';

    protected static ?int $navigationSort = 40;

    public static function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                DatePicker::make('date')->label('Tanggal')->required()->unique(ignoreRecord: true),
                TextInput::make('name')->label('Keterangan')->required(),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('date', 'desc')
            ->columns([
                TextColumn::make('date')->label('Tanggal')->date('l, d M Y')->sortable(),
                TextColumn::make('name')->label('Keterangan')->searchable(),
                IconColumn::make('is_collective_leave')->label('Cuti bersama')->boolean()
                    ->tooltip(fn (Holiday $record): ?string => $record->is_collective_leave ? 'Diatur dari menu Cuti Bersama' : null),
            ])
            ->filters([
                SelectFilter::make('year')->label('Tahun')
                    ->options(fn (): array => collect(range(now()->year + 1, now()->year - 3))->mapWithKeys(fn (int $year): array => [$year => $year])->all())
                    ->default(now()->year)
                    ->query(fn ($query, array $data) => $query->when($data['value'] ?? null, fn ($query, $year) => $query->whereYear('date', $year))),
            ])
            ->recordActions([
                EditAction::make()->hidden(fn (Holiday $record): bool => $record->collective_leave_id !== null),
                DeleteAction::make()->hidden(fn (Holiday $record): bool => $record->collective_leave_id !== null),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ManageHolidays::route('/'),
        ];
    }
}
