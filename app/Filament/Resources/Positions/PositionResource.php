<?php

namespace App\Filament\Resources\Positions;

use App\Enums\PositionLevel;
use App\Filament\Resources\Positions\Pages\ManagePositions;
use App\Models\Position;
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

class PositionResource extends Resource
{
    protected static ?string $model = Position::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedIdentification;

    protected static string|UnitEnum|null $navigationGroup = 'Pengaturan';

    protected static ?string $modelLabel = 'jabatan';

    protected static ?string $pluralModelLabel = 'Jabatan';

    protected static ?string $slug = 'jabatan';

    protected static ?int $navigationSort = 30;

    public static function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                TextInput::make('name')->label('Nama jabatan')->required()->unique(ignoreRecord: true),
                Select::make('level')->label('Jenjang')->options(PositionLevel::class)->required()
                    ->helperText('Dipakai aturan approval, misal "atasan pertama minimal GM".'),
                Toggle::make('can_request_purchase')->label('Boleh mengajukan purchase')
                    ->helperText('Untuk jabatan di bawah Kepala, misalnya Admin Produksi. Kepala ke atas selalu boleh.'),
                Toggle::make('can_submit_overtime')->label('Boleh membuat SPL lembur')
                    ->helperText('Untuk admin yang mengisi SPL atas nama kepala bagian. Kepala ke atas dan HRD selalu boleh.'),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('level', 'desc')
            ->columns([
                TextColumn::make('name')->label('Jabatan')->searchable(),
                TextColumn::make('level')->label('Jenjang')->badge()->sortable(),
                TextColumn::make('employees_count')->label('Karyawan')->counts('employees'),
                IconColumn::make('can_request_purchase')->label('Ajukan purchase')->boolean()->toggleable(),
                IconColumn::make('can_submit_overtime')->label('Buat SPL')->boolean()->toggleable(),
            ])
            ->recordActions([
                EditAction::make(),
                DeleteAction::make(),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ManagePositions::route('/'),
        ];
    }
}
