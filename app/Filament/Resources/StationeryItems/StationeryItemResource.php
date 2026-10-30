<?php

namespace App\Filament\Resources\StationeryItems;

use App\Filament\Resources\StationeryItems\Pages\ManageStationeryItems;
use App\Filament\Resources\StationeryItems\Pages\ViewStationeryItem;
use App\Filament\Resources\StationeryItems\RelationManagers\MovementsRelationManager;
use App\Models\Branch;
use App\Models\StationeryItem;
use App\Services\StationeryService;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Infolists\Components\TextEntry;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use UnitEnum;

class StationeryItemResource extends Resource
{
    protected static ?string $model = StationeryItem::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedCube;

    protected static string|UnitEnum|null $navigationGroup = 'Aset & Umum';

    protected static ?string $modelLabel = 'barang ATK';

    protected static ?string $pluralModelLabel = 'Stok ATK';

    protected static ?string $slug = 'stok-atk';

    protected static ?string $recordTitleAttribute = 'name';

    protected static ?int $navigationSort = 21;

    public static function getNavigationBadge(): ?string
    {
        if (! auth()->user()?->isHrd()) {
            return null;
        }

        $low = StationeryItem::query()->where('is_active', true)->where('minimum_stock', '>', 0)->whereColumn('stock', '<=', 'minimum_stock')->count();

        return $low > 0 ? (string) $low : null;
    }

    public static function getNavigationBadgeColor(): ?string
    {
        return 'danger';
    }

    public static function getNavigationBadgeTooltip(): ?string
    {
        return 'Stok di bawah minimum';
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->columns(3)->components([
            TextInput::make('code')->label('Kode')->required()->maxLength(30)->unique(ignoreRecord: true),
            TextInput::make('name')->label('Nama barang')->required()->maxLength(150)->columnSpan(2),
            TextInput::make('specification')->label('Spesifikasi')->maxLength(200)->columnSpan(2),
            TextInput::make('category')->label('Kategori')->placeholder('Contoh: Alat tulis, Kertas')->maxLength(100),
            TextInput::make('unit')->label('Satuan')->required()->maxLength(30)->disabledOn('edit')
                ->helperText('Tidak bisa diubah setelah disimpan. Buat barang baru untuk satuan lain.'),
            Select::make('branch_id')->label('Gudang / cabang')->required()->disabledOn('edit')
                ->options(fn (): array => Branch::query()->orderBy('name')->pluck('name', 'id')->all()),
            TextInput::make('minimum_stock')->label('Stok minimum')->integer()->minValue(0)->default(0)->required()
                ->helperText('Diberi tanda merah bila stok sampai batas ini.'),
            TextInput::make('initial_stock')->label('Stok awal')->integer()->minValue(0)->maxValue(1_000_000)->default(0)->required()->visibleOn('create'),
            Toggle::make('is_active')->label('Tampil di katalog bon')->default(true)->inline(false),
        ]);
    }

    public static function infolist(Schema $schema): Schema
    {
        return $schema->components([
            Section::make()->columns(4)->columnSpanFull()->schema([
                TextEntry::make('code')->label('Kode'),
                TextEntry::make('branch.name')->label('Gudang'),
                TextEntry::make('stock')->label('Stok')->formatStateUsing(fn (StationeryItem $record): string => "{$record->stock} {$record->unit}")
                    ->color(fn (StationeryItem $record): ?string => $record->isLow() ? 'danger' : null),
                TextEntry::make('minimum_stock')->label('Minimum'),
                TextEntry::make('specification')->label('Spesifikasi')->placeholder('-')->columnSpan(2),
                TextEntry::make('category')->label('Kategori')->placeholder('-'),
            ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('name')
            ->emptyStateHeading('Katalog ATK masih kosong')
            ->emptyStateIcon(Heroicon::OutlinedCube)
            ->columns([
                TextColumn::make('code')->label('Kode')->searchable()->sortable(),
                TextColumn::make('name')->label('Barang')->weight('medium')->searchable()->sortable()
                    ->description(fn (StationeryItem $record): ?string => $record->specification),
                TextColumn::make('category')->label('Kategori')->placeholder('-')->toggleable(),
                TextColumn::make('branch.name')->label('Gudang'),
                TextColumn::make('stock')->label('Stok')->sortable()
                    ->formatStateUsing(fn (StationeryItem $record): string => "{$record->stock} {$record->unit}")
                    ->color(fn (StationeryItem $record): ?string => $record->isLow() ? 'danger' : null)
                    ->weight(fn (StationeryItem $record): ?string => $record->isLow() ? 'bold' : null)
                    ->description(fn (StationeryItem $record): ?string => $record->minimum_stock > 0 ? "min. {$record->minimum_stock}" : null),
                IconColumn::make('is_active')->label('Di katalog')->boolean(),
            ])
            ->filters([
                SelectFilter::make('branch_id')->label('Gudang')->relationship('branch', 'name'),
                Filter::make('low')->label('Stok di bawah minimum')
                    ->query(fn (Builder $query) => $query->where('minimum_stock', '>', 0)->whereColumn('stock', '<=', 'minimum_stock')),
            ])
            ->recordUrl(fn (StationeryItem $record): string => self::getUrl('view', ['record' => $record]))
            ->recordActions([
                self::adjustAction(),
                EditAction::make(),
            ]);
    }

    public static function adjustAction(): Action
    {
        return Action::make('adjust')
            ->label('Ubah stok')
            ->icon(Heroicon::OutlinedPlusCircle)
            ->schema([
                TextInput::make('delta')->label('Tambah / kurangi')->integer()->required()
                    ->helperText('Angka positif untuk barang masuk, negatif untuk barang rusak/hilang/selisih opname.'),
                TextInput::make('reason')->label('Alasan')->required()->minLength(5)->maxLength(200)->placeholder('Contoh: Pembelian PO-123, opname Oktober'),
            ])
            ->action(function (StationeryItem $record, array $data, StationeryService $service): void {
                $service->adjust($record, (int) $data['delta'], $data['reason'], auth()->user());
                Notification::make()->title("Stok {$record->name} sekarang {$record->stock} {$record->unit}")->success()->send();
            });
    }

    public static function getRelations(): array
    {
        return [
            MovementsRelationManager::class,
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => ManageStationeryItems::route('/'),
            'view' => ViewStationeryItem::route('/{record}'),
        ];
    }
}
