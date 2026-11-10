<?php

namespace App\Filament\Resources\OvertimeTypes;

use App\Enums\OvertimePayMethod;
use App\Filament\Resources\OvertimeTypes\Pages\ManageOvertimeTypes;
use App\Models\OvertimeType;
use App\Policies\OvertimeTypePolicy;
use BackedEnum;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Radio;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use UnitEnum;

/**
 * Jenis lembur dan cara hitungnya (Lembur Biasa, Cuci Jerigen, Spray, ...). HRD mengisi tarif; cara hitung diatur Tim IT.
 */
class OvertimeTypeResource extends Resource
{
    protected static ?string $model = OvertimeType::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedCalculator;

    protected static string|UnitEnum|null $navigationGroup = 'Pengaturan';

    protected static ?string $modelLabel = 'jenis lembur';

    protected static ?string $pluralModelLabel = 'Jenis Lembur';

    protected static ?string $slug = 'jenis-lembur';

    protected static ?int $navigationSort = 41;

    public static function form(Schema $schema): Schema
    {
        $method = fn (Get $get): ?OvertimePayMethod => $get('pay_method') instanceof OvertimePayMethod ? $get('pay_method') : OvertimePayMethod::tryFrom((string) $get('pay_method'));

        $locked = fn (): bool => ! OvertimeTypePolicy::canChangeStructure(auth()->user());

        return $schema
            ->components([
                TextInput::make('name')->label('Nama')->disabled($locked)->required()->maxLength(100)->unique(ignoreRecord: true)->placeholder('Contoh: Lembur Cuci Jerigen'),
                Radio::make('pay_method')->label('Cara hitung')->disabled($locked)->options(OvertimePayMethod::class)->default(OvertimePayMethod::EmployeeRate->value)->required()->live()->columnSpanFull(),
                TextInput::make('rate')->label(fn (Get $get): string => match ($method($get)) {
                    OvertimePayMethod::FixedHourly => 'Tarif per jam',
                    OvertimePayMethod::PerPerson => 'Nominal per orang per SPL',
                    OvertimePayMethod::PerUnit => 'Tarif per satuan',
                    default => 'Tarif',
                })->numeric()->integer()->minValue(0)->maxValue(100_000_000)->prefix('Rp')->default(0)
                    ->visible(fn (Get $get): bool => $method($get) !== OvertimePayMethod::EmployeeRate)
                    ->required(fn (Get $get): bool => $method($get) !== OvertimePayMethod::EmployeeRate),
                TextInput::make('unit_label')->label('Satuan')->disabled($locked)->maxLength(30)->placeholder('jerigen, drum, unit')
                    ->visible(fn (Get $get): bool => $method($get) === OvertimePayMethod::PerUnit)
                    ->required(fn (Get $get): bool => $method($get) === OvertimePayMethod::PerUnit)
                    ->helperText('Jumlah hasil diisi saat "Isi hasil pekerjaan" di SPL.'),
                Toggle::make('uses_multiplier')->disabled($locked)->label('Dikali pengali Sabtu/Minggu/libur nasional')->default(true)
                    ->visible(fn (Get $get): bool => $method($get)?->isHourly() ?? true),
                Toggle::make('gets_meal_allowance')->disabled($locked)->label('Dapat uang makan (aturan di menu Aturan Lembur)')->default(true),
                Textarea::make('description')->label('Keterangan')->maxLength(1000)->columnSpanFull(),
                Toggle::make('is_default')->disabled($locked)->label('Jenis bawaan saat membuat SPL'),
                Toggle::make('is_active')->disabled($locked)->label('Aktif')->default(true),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('name')
            ->columns([
                TextColumn::make('name')->label('Nama')->searchable()
                    ->description(fn (OvertimeType $record): ?string => $record->description),
                TextColumn::make('summary')->label('Cara hitung')->state(fn (OvertimeType $record): string => $record->summary())->wrap(),
                IconColumn::make('is_default')->label('Bawaan')->boolean(),
                IconColumn::make('is_active')->label('Aktif')->boolean(),
            ])
            ->recordActions([
                EditAction::make(),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ManageOvertimeTypes::route('/'),
        ];
    }
}
