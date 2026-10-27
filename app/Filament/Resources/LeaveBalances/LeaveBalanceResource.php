<?php

namespace App\Filament\Resources\LeaveBalances;

use App\Filament\Resources\LeaveBalances\Pages\ManageLeaveBalances;
use App\Models\LeaveBalance;
use BackedEnum;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use UnitEnum;

class LeaveBalanceResource extends Resource
{
    protected static ?string $model = LeaveBalance::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedScale;

    protected static string|UnitEnum|null $navigationGroup = 'Karyawan';

    protected static ?string $modelLabel = 'saldo cuti';

    protected static ?string $pluralModelLabel = 'Saldo Cuti';

    protected static ?string $slug = 'saldo-cuti';

    protected static ?int $navigationSort = 30;

    public static function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                Select::make('employee_id')->label('Karyawan')->relationship('employee', 'name')->searchable()->preload()->required(),
                TextInput::make('year')->label('Tahun')->numeric()->default(now()->year)->required(),
                TextInput::make('entitled_days')->label('Hak cuti (hari)')->numeric()->default(12)->required(),
                TextInput::make('carried_over_days')->label('Sisa tahun lalu (hari)')->numeric()->default(0)->required(),
                TextInput::make('used_days')->label('Terpakai (hari)')->numeric()->default(0)->required()
                    ->helperText('Bertambah otomatis saat cuti disetujui. Ubah manual hanya untuk saldo awal.'),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('year', 'desc')
            ->columns([
                TextColumn::make('employee.nik')->label('NIK')->searchable(),
                TextColumn::make('employee.name')->label('Karyawan')->searchable(),
                TextColumn::make('year')->label('Tahun')->sortable(),
                TextColumn::make('entitled_days')->label('Hak'),
                TextColumn::make('carried_over_days')->label('Sisa lalu'),
                TextColumn::make('used_days')->label('Terpakai'),
                TextColumn::make('remaining')->label('Sisa')->state(fn (LeaveBalance $record): float => $record->remainingDays())->badge()
                    ->color(fn (float $state): string => $state <= 0 ? 'danger' : ($state <= 3 ? 'warning' : 'success')),
            ])
            ->filters([
                SelectFilter::make('year')->label('Tahun')->options(fn (): array => collect(range(now()->year + 1, now()->year - 3))->mapWithKeys(fn (int $year): array => [$year => $year])->all())->default(now()->year),
            ])
            ->recordActions([
                EditAction::make(),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ManageLeaveBalances::route('/'),
        ];
    }
}
