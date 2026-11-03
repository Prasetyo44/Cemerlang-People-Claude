<?php

namespace App\Filament\Resources\SupplierVehicleChecks;

use App\Enums\GateVehicleType;
use App\Filament\Resources\GatePasses\GatePassResource;
use App\Filament\Resources\SupplierVehicleChecks\Pages\ManageSupplierVehicleChecks;
use App\Filament\Resources\SupplierVehicleChecks\Pages\ViewSupplierVehicleCheck;
use App\Models\SupplierVehicleCheck;
use App\Services\GatePassService;
use App\Services\SupplierVehicleService;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\ToggleButtons;
use Filament\Infolists\Components\TextEntry;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\UploadedFile;
use UnitEnum;

/**
 * Pengecekan kendaraan supplier yang datang mengirim barang: jam masuk, nomor polisi, jenis kendaraan, sopir,
 * PT supplier, barang yang dikirim, dan jam keluar.
 */
class SupplierVehicleCheckResource extends Resource
{
    protected static ?string $model = SupplierVehicleCheck::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedTruck;

    protected static string|UnitEnum|null $navigationGroup = 'Absensi';

    protected static ?string $navigationLabel = 'Kendaraan Supplier';

    protected static ?string $modelLabel = 'kendaraan supplier';

    protected static ?string $pluralModelLabel = 'Kendaraan Supplier';

    protected static ?string $slug = 'kendaraan-supplier';

    protected static ?int $navigationSort = 40;

    public static function getNavigationBadge(): ?string
    {
        $inside = SupplierVehicleCheck::query()->inside()->count();

        return $inside > 0 ? (string) $inside : null;
    }

    public static function getNavigationBadgeTooltip(): ?string
    {
        return 'Masih di dalam';
    }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->with(['arrivedBy', 'leftBy', 'attachments']);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('arrived_at', 'desc')
            ->emptyStateHeading('Belum ada kendaraan supplier')
            ->emptyStateDescription('Security mencatat kendaraan supplier yang datang dari tombol "Catat kedatangan", lalu "Catat keluar" saat pergi.')
            ->columns([
                TextColumn::make('vehicle_plate')->label('Kendaraan')->searchable()->weight('medium')
                    ->description(fn (SupplierVehicleCheck $record): string => $record->vehicle_type->getLabel()),
                TextColumn::make('supplier_name')->label('PT supplier')->searchable()->sortable()
                    ->description(fn (SupplierVehicleCheck $record): string => 'Sopir: '.$record->driver_name),
                TextColumn::make('goods')->label('Barang dikirim')->limit(40)->searchable()
                    ->description(fn (SupplierVehicleCheck $record): ?string => $record->delivery_note_number !== null ? 'SJ '.$record->delivery_note_number : null),
                TextColumn::make('arrived_at')->label('Jam masuk')->dateTime('j M H:i')->sortable(),
                TextColumn::make('left_at')->label('Jam keluar')->badge()
                    ->state(fn (SupplierVehicleCheck $record): string => $record->left_at?->format('j M H:i') ?? 'Masih di dalam')
                    ->description(fn (SupplierVehicleCheck $record): ?string => $record->durationLabel())
                    ->color(fn (SupplierVehicleCheck $record): string => $record->isInside() ? 'warning' : 'success'),
            ])
            ->filters([
                TernaryFilter::make('inside')->label('Status')->placeholder('Semua')->trueLabel('Masih di dalam')->falseLabel('Sudah keluar')
                    ->queries(true: fn (Builder $query) => $query->whereNull('left_at'), false: fn (Builder $query) => $query->whereNotNull('left_at')),
                Filter::make('today')->label('Hari ini')->query(fn (Builder $query) => $query->whereDate('arrived_at', today())),
            ])
            ->recordActions([
                ViewAction::make()->label('Lihat'),
                self::departAction(),
            ]);
    }

    public static function infolist(Schema $schema): Schema
    {
        return $schema
            ->columns(3)
            ->components([
                Section::make('Kendaraan supplier')
                    ->icon(Heroicon::OutlinedTruck)
                    ->columnSpan(2)
                    ->columns(2)
                    ->schema([
                        TextEntry::make('code')->label('Nomor'),
                        TextEntry::make('status')->label('Status')->badge()
                            ->state(fn (SupplierVehicleCheck $record): string => $record->isInside() ? 'Masih di dalam' : 'Sudah keluar')
                            ->color(fn (SupplierVehicleCheck $record): string => $record->isInside() ? 'warning' : 'success'),
                        TextEntry::make('vehicle_plate')->label('Plat nomor')
                            ->formatStateUsing(fn (SupplierVehicleCheck $record): string => $record->vehicle_plate.' · '.$record->vehicle_type->getLabel()),
                        TextEntry::make('driver_name')->label('Pengendara / sopir'),
                        TextEntry::make('supplier_name')->label('PT supplier'),
                        TextEntry::make('delivery_note_number')->label('No. surat jalan')->placeholder('-'),
                        TextEntry::make('goods')->label('Barang yang dikirim')->columnSpanFull(),
                        TextEntry::make('arrived_at')->label('Jam masuk')->dateTime('d M Y H:i')
                            ->helperText(fn (SupplierVehicleCheck $record): string => 'Dicatat '.($record->arrivedBy?->name ?? '-').($record->arrival_note !== null ? ' · '.$record->arrival_note : '')),
                        TextEntry::make('left_at')->label('Jam keluar')->dateTime('d M Y H:i')->placeholder('Masih di dalam')
                            ->helperText(fn (SupplierVehicleCheck $record): ?string => $record->left_at === null ? null
                                : 'Dicatat '.($record->leftBy?->name ?? '-').' · lama '.$record->durationLabel().($record->departure_note !== null ? ' · '.$record->departure_note : '')),
                    ]),
                Section::make('Foto')
                    ->icon(Heroicon::OutlinedPhoto)
                    ->columnSpan(1)
                    ->schema([
                        TextEntry::make('photos')->hiddenLabel()->html()
                            ->state(fn (SupplierVehicleCheck $record): string => GatePassResource::photoGallery($record)),
                    ]),
            ]);
    }

    public static function arriveAction(): Action
    {
        return Action::make('arrive')
            ->label('Catat kedatangan')
            ->icon(Heroicon::OutlinedArrowRightEndOnRectangle)
            ->visible(fn (): bool => GatePassService::canRecord(auth()->user()))
            ->modalHeading('Kedatangan kendaraan supplier')
            ->modalWidth('2xl')
            ->schema([
                Grid::make(2)->schema([
                    TextInput::make('vehicle_plate')->label('Plat nomor kendaraan')->required()->maxLength(20)->placeholder('B 1234 XYZ'),
                    ToggleButtons::make('vehicle_type')->label('Jenis kendaraan')->required()->inline()
                        ->options(collect(SupplierVehicleService::vehicleTypes())->mapWithKeys(fn (GateVehicleType $type): array => [$type->value => $type->getLabel()])->all())
                        ->default(GateVehicleType::Car->value),
                    TextInput::make('driver_name')->label('Pengendara / sopir')->required()->maxLength(120),
                    TextInput::make('supplier_name')->label('Nama PT supplier')->required()->maxLength(150)
                        ->datalist(fn (SupplierVehicleService $service): array => $service->knownSuppliers()->all()),
                ]),
                Textarea::make('goods')->label('Nama barang yang dikirim')->required()->maxLength(2000)->rows(2)
                    ->placeholder('Contoh: Kertas karton 20 bal, tinta hitam 5 drum'),
                Grid::make(2)->schema([
                    TextInput::make('delivery_note_number')->label('No. surat jalan (boleh kosong)')->maxLength(60),
                    TextInput::make('note')->label('Catatan (boleh kosong)')->maxLength(1000),
                ]),
                FileUpload::make('photos')->label('Foto surat jalan / barang (boleh kosong)')->image()->multiple()
                    ->maxFiles(SupplierVehicleService::MAX_PHOTOS)->maxSize(4096)->storeFiles(false),
            ])
            ->action(function (array $data, SupplierVehicleService $service): void {
                $photos = array_values(array_filter((array) ($data['photos'] ?? []), fn ($file): bool => $file instanceof UploadedFile));
                $check = $service->arrive($data, $photos, auth()->user());

                Notification::make()->title("{$check->vehicle_plate} dicatat masuk")->body($check->supplier_name)->success()->send();
            });
    }

    public static function departAction(): Action
    {
        return Action::make('depart')
            ->label('Catat keluar')
            ->icon(Heroicon::OutlinedArrowLeftStartOnRectangle)
            ->color('success')
            ->visible(fn (SupplierVehicleCheck $record): bool => $record->isInside() && GatePassService::canRecord(auth()->user()))
            ->modalHeading(fn (SupplierVehicleCheck $record): string => "Catat keluar: {$record->vehicle_plate}")
            ->modalDescription(fn (SupplierVehicleCheck $record): string => "{$record->supplier_name} · masuk {$record->arrived_at->format('H:i')}")
            ->schema([
                Textarea::make('note')->label('Catatan (boleh kosong)')->maxLength(1000)->rows(2)->placeholder('Misalnya: barang sudah diterima gudang'),
            ])
            ->action(function (SupplierVehicleCheck $record, array $data, SupplierVehicleService $service): void {
                $service->depart($record, auth()->user(), $data['note'] ?? null);
                Notification::make()->title("{$record->vehicle_plate} sudah keluar")->success()->send();
            });
    }

    public static function getPages(): array
    {
        return [
            'index' => ManageSupplierVehicleChecks::route('/'),
            'view' => ViewSupplierVehicleCheck::route('/{record}'),
        ];
    }
}
