<?php

namespace App\Filament\Resources\LeaveTypes;

use App\Enums\LeaveCategory;
use App\Filament\Resources\LeaveTypes\Pages\ManageLeaveTypes;
use App\Models\LeaveType;
use BackedEnum;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use UnitEnum;

class LeaveTypeResource extends Resource
{
    protected static ?string $model = LeaveType::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedTag;

    protected static string|UnitEnum|null $navigationGroup = 'Pengaturan';

    protected static ?string $modelLabel = 'jenis cuti/izin';

    protected static ?string $pluralModelLabel = 'Jenis Cuti & Izin';

    protected static ?string $slug = 'jenis-cuti';

    protected static ?int $navigationSort = 40;

    public static function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                TextInput::make('code')->label('Kode')->required()->maxLength(20)->unique(ignoreRecord: true),
                TextInput::make('name')->label('Nama')->required(),
                Select::make('category')->label('Kelompok')->options(LeaveCategory::class)->required(),
                TextInput::make('max_days')->label('Maksimal hari per pengajuan')->numeric()->helperText('Kosongkan bila tidak dibatasi.'),
                Toggle::make('deducts_balance')->label('Memotong saldo cuti tahunan'),
                Toggle::make('requires_attachment')->label('Wajib lampiran foto (misal SKD)'),
                Toggle::make('is_active')->label('Aktif')->default(true),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('code')->label('Kode')->searchable(),
                TextColumn::make('name')->label('Nama')->searchable(),
                TextColumn::make('category')->label('Kelompok')->badge(),
                TextColumn::make('max_days')->label('Maks. hari')->placeholder('-'),
                IconColumn::make('deducts_balance')->label('Potong saldo')->boolean(),
                IconColumn::make('requires_attachment')->label('Wajib lampiran')->boolean(),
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
            'index' => ManageLeaveTypes::route('/'),
        ];
    }
}
