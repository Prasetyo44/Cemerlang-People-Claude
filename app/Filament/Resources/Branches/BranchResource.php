<?php

namespace App\Filament\Resources\Branches;

use App\Filament\Resources\Branches\Pages\ManageBranches;
use App\Models\Branch;
use BackedEnum;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use UnitEnum;

class BranchResource extends Resource
{
    protected static ?string $model = Branch::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedBuildingOffice2;

    protected static string|UnitEnum|null $navigationGroup = 'Pengaturan';

    protected static ?string $modelLabel = 'cabang';

    protected static ?string $pluralModelLabel = 'Cabang & Lokasi';

    protected static ?string $slug = 'cabang';

    protected static ?int $navigationSort = 10;

    public static function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                TextInput::make('code')->label('Kode')->required()->maxLength(20)->unique(ignoreRecord: true),
                TextInput::make('name')->label('Nama cabang')->required(),
                Textarea::make('address')->label('Alamat')->columnSpanFull(),
                TextInput::make('latitude')->label('Latitude')->numeric()->helperText('Salin dari Google Maps, contoh -6.1783'),
                TextInput::make('longitude')->label('Longitude')->numeric()->helperText('Contoh 106.6319'),
                TextInput::make('radius_m')->label('Radius lokasi (meter)')->numeric()->required()->default(100),
                Toggle::make('is_active')->label('Aktif')->default(true),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('code')->label('Kode')->searchable(),
                TextColumn::make('name')->label('Nama')->searchable(),
                TextColumn::make('employees_count')->label('Karyawan')->counts('employees'),
                TextColumn::make('radius_m')->label('Radius (m)'),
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
            'index' => ManageBranches::route('/'),
        ];
    }
}
