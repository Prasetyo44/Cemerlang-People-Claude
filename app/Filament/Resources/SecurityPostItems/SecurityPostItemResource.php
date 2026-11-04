<?php

namespace App\Filament\Resources\SecurityPostItems;

use App\Filament\Resources\SecurityPostItems\Pages\ManageSecurityPostItems;
use App\Models\SecurityPostItem;
use BackedEnum;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use UnitEnum;

/**
 * Daftar barang inventaris pos jaga yang diperiksa setiap serah terima. Diatur HRD/GA atau Danru.
 */
class SecurityPostItemResource extends Resource
{
    protected static ?string $model = SecurityPostItem::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedArchiveBox;

    protected static string|UnitEnum|null $navigationGroup = 'Absensi';

    protected static ?string $navigationLabel = 'Barang Pos Jaga';

    protected static ?string $modelLabel = 'barang pos jaga';

    protected static ?string $pluralModelLabel = 'Barang Pos Jaga';

    protected static ?string $slug = 'barang-pos-jaga';

    protected static ?int $navigationSort = 43;

    public static function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                TextInput::make('name')->label('Nama barang')->required()->maxLength(120)->placeholder('Contoh: HT - Charger HT'),
                TextInput::make('quantity')->label('Jumlah')->required()->maxLength(30)->placeholder('Contoh: 2 - 2'),
                TextInput::make('sort')->label('Urutan')->integer()->minValue(0)->default(0),
                Toggle::make('is_active')->label('Aktif')->default(true)->inline(false)
                    ->helperText('Barang nonaktif tidak muncul di buku jaga baru.'),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('sort')
            ->reorderable('sort')
            ->emptyStateHeading('Belum ada barang pos jaga')
            ->emptyStateDescription('Contoh: buku mutasi, HT dan charger, kartu visitor, senter, jas hujan dan payung.')
            ->columns([
                TextColumn::make('name')->label('Barang')->searchable()->weight('medium'),
                TextColumn::make('quantity')->label('Jumlah'),
                IconColumn::make('is_active')->label('Aktif')->boolean(),
            ])
            ->recordActions([
                EditAction::make()->label('Ubah'),
                DeleteAction::make()->label('Hapus'),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ManageSecurityPostItems::route('/'),
        ];
    }
}
