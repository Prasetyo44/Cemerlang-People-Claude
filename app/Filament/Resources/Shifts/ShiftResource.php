<?php

namespace App\Filament\Resources\Shifts;

use App\Filament\Resources\Shifts\Pages\ManageShifts;
use App\Models\Shift;
use BackedEnum;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\TimePicker;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use UnitEnum;

class ShiftResource extends Resource
{
    protected static ?string $model = Shift::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedClock;

    protected static string|UnitEnum|null $navigationGroup = 'Absensi';

    protected static ?string $modelLabel = 'shift';

    protected static ?string $pluralModelLabel = 'Shift & Jam Kerja';

    protected static ?string $slug = 'shift';

    protected static ?int $navigationSort = 30;

    public static function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                TextInput::make('name')->label('Nama shift')->required(),
                TimePicker::make('start_time')->label('Jam masuk')->seconds(false)->required(),
                TimePicker::make('end_time')->label('Jam pulang')->seconds(false)->required()->helperText('Lebih awal dari jam masuk berarti shift malam (pulang besok).'),
                TextInput::make('break_minutes')->label('Istirahat (menit)')->numeric()->default(60)->required(),
                TextInput::make('late_tolerance_minutes')->label('Toleransi terlambat (menit)')->numeric()->default(0)->required(),
                CheckboxList::make('work_days')->label('Hari kerja')->options([1 => 'Senin', 2 => 'Selasa', 3 => 'Rabu', 4 => 'Kamis', 5 => 'Jumat', 6 => 'Sabtu', 7 => 'Minggu'])
                    ->columns(4)->default([1, 2, 3, 4, 5])->required()->columnSpanFull(),
                Toggle::make('is_active')->label('Aktif')->default(true),
                Toggle::make('is_security')->label('Shift security')
                    ->helperText('Muncul sebagai pilihan di Jadwal Jaga Security dan buku jaga.'),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('name')->label('Shift')->searchable(),
                TextColumn::make('start_time')->label('Masuk')->time('H:i'),
                TextColumn::make('end_time')->label('Pulang')->time('H:i'),
                TextColumn::make('late_tolerance_minutes')->label('Toleransi')->suffix(' mnt'),
                TextColumn::make('work_days')->label('Hari kerja')
                    ->formatStateUsing(fn ($state): string => collect(is_array($state) ? $state : explode(',', (string) $state))
                        ->map(fn ($day): string => ['', 'Sen', 'Sel', 'Rab', 'Kam', 'Jum', 'Sab', 'Min'][(int) $day] ?? '')->implode(', ')),
                IconColumn::make('is_security')->label('Security')->boolean(),
                IconColumn::make('is_active')->label('Aktif')->boolean(),
            ])
            ->recordActions([
                EditAction::make(),
                DeleteAction::make(),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ManageShifts::route('/'),
        ];
    }
}
