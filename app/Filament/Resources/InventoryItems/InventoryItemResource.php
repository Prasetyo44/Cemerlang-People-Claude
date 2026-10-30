<?php

namespace App\Filament\Resources\InventoryItems;

use App\Enums\InventoryCategory;
use App\Enums\InventoryCondition;
use App\Enums\InventoryStatus;
use App\Filament\Resources\InventoryItems\Pages\ManageInventoryItems;
use App\Filament\Resources\InventoryItems\Pages\ViewInventoryItem;
use App\Filament\Resources\InventoryItems\RelationManagers\LoansRelationManager;
use App\Filament\Resources\InventoryLoans\InventoryLoanResource;
use App\Models\Department;
use App\Models\InventoryItem;
use App\Models\User;
use App\Policies\InventoryItemPolicy;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Actions\EditAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Infolists\Components\TextEntry;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Support\Exceptions\Halt;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use UnitEnum;

class InventoryItemResource extends Resource
{
    protected static ?string $model = InventoryItem::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedArchiveBox;

    protected static string|UnitEnum|null $navigationGroup = 'Aset & Umum';

    protected static ?string $modelLabel = 'inventaris';

    protected static ?string $pluralModelLabel = 'Inventaris';

    protected static ?string $slug = 'inventaris';

    protected static ?string $recordTitleAttribute = 'name';

    protected static ?int $navigationSort = 10;

    /**
     * @return Builder<InventoryItem>
     */
    public static function getEloquentQuery(): Builder
    {
        /** @var User|null $user */
        $user = auth()->user();
        $query = parent::getEloquentQuery()->with('department');

        return $user !== null && InventoryItemPolicy::seesAll($user)
            ? $query
            : $query->where('department_id', $user?->employee?->department_id ?? 0);
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('Barang')->columns(3)->columnSpanFull()->schema([
                TextInput::make('name')->label('Nama barang')->required()->maxLength(150)->columnSpan(2),
                Select::make('category')->label('Kategori')->options(InventoryCategory::class)->required(),
                Select::make('department_id')->label('Departemen pemilik')->required()
                    ->options(fn (): array => self::departmentOptions())
                    ->default(fn (): ?int => auth()->user()->employee?->department_id),
                TextInput::make('brand')->label('Merek')->maxLength(100),
                TextInput::make('model')->label('Model / tipe')->maxLength(100),
                TextInput::make('serial_number')->label('Nomor seri')->maxLength(100)->unique(ignoreRecord: true)->live(onBlur: true)
                    ->helperText('Barang bernomor seri dicatat satu unit per baris.'),
                TextInput::make('quantity')->label('Jumlah')->integer()->minValue(1)->maxValue(1_000_000)->default(1)->required()
                    ->maxValue(fn (Get $get): int => filled($get('serial_number')) ? 1 : 1_000_000),
                TextInput::make('unit')->label('Satuan')->default('unit')->required()->maxLength(30),
                TextInput::make('location')->label('Lokasi')->required()->maxLength(150),
                TextInput::make('custodian')->label('Penanggung jawab')->required()->maxLength(150),
                Select::make('condition')->label('Kondisi')->options(InventoryCondition::class)->default(InventoryCondition::Good)->required(),
                Select::make('status')->label('Status')->required()->default(InventoryStatus::InUse)
                    ->options(collect(InventoryStatus::cases())->reject(fn (InventoryStatus $status): bool => $status === InventoryStatus::Archived)
                        ->mapWithKeys(fn (InventoryStatus $status): array => [$status->value => $status->getLabel()])->all()),
            ]),
            Section::make('Pembelian & garansi')->columns(4)->columnSpanFull()->collapsible()->schema([
                DatePicker::make('acquired_on')->label('Tanggal perolehan')->maxDate(today()),
                TextInput::make('unit_cost')->label('Harga per unit')->integer()->minValue(0)->prefix('Rp'),
                TextInput::make('vendor')->label('Vendor')->maxLength(150),
                DatePicker::make('warranty_until')->label('Garansi sampai'),
            ]),
            Section::make('Cek fisik terakhir')->columns(2)->columnSpanFull()->collapsible()->schema([
                DatePicker::make('verified_on')->label('Tanggal cek')->maxDate(today())->live(),
                TextInput::make('verified_quantity')->label('Jumlah ditemukan')->integer()->minValue(0)
                    ->required(fn (Get $get): bool => filled($get('verified_on'))),
                Textarea::make('notes')->label('Catatan')->rows(2)->maxLength(2000)->columnSpanFull(),
            ]),
        ]);
    }

    public static function infolist(Schema $schema): Schema
    {
        return $schema->components([
            Section::make()->columns(4)->columnSpanFull()->schema([
                TextEntry::make('code')->label('Kode'),
                TextEntry::make('department.name')->label('Departemen'),
                TextEntry::make('category')->label('Kategori'),
                TextEntry::make('available')->label('Jumlah / tersedia')
                    ->state(fn (InventoryItem $record): string => "{$record->quantity} {$record->unit} / {$record->availableQuantity()} tersedia"),
                TextEntry::make('brand')->label('Merek / model')->state(fn (InventoryItem $record): string => trim("{$record->brand} {$record->model}") ?: '-'),
                TextEntry::make('serial_number')->label('Nomor seri')->placeholder('-'),
                TextEntry::make('location')->label('Lokasi'),
                TextEntry::make('custodian')->label('Penanggung jawab'),
                TextEntry::make('condition')->label('Kondisi')->badge(),
                TextEntry::make('status')->label('Status')->badge(),
                TextEntry::make('acquired_on')->label('Perolehan')->date('d M Y')->placeholder('-'),
                TextEntry::make('unit_cost')->label('Harga per unit')->money('IDR', locale: 'id')->placeholder('-'),
                TextEntry::make('vendor')->label('Vendor')->placeholder('-'),
                TextEntry::make('warranty_until')->label('Garansi sampai')->date('d M Y')->placeholder('-'),
                TextEntry::make('verified_on')->label('Cek fisik')->placeholder('Belum pernah')
                    ->formatStateUsing(fn (InventoryItem $record): string => $record->verified_on->translatedFormat('d M Y').' · ditemukan '.$record->verified_quantity
                        .($record->physicalDifference() ? ' (selisih '.$record->physicalDifference().')' : '')),
                TextEntry::make('notes')->label('Catatan')->placeholder('-')->columnSpanFull()
                    ->formatStateUsing(fn (string $state): string => nl2br(e($state)))->html(),
            ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('code')
            ->emptyStateHeading('Belum ada inventaris')
            ->emptyStateIcon(Heroicon::OutlinedArchiveBox)
            ->columns([
                TextColumn::make('code')->label('Kode')->searchable()->sortable(),
                TextColumn::make('name')->label('Barang')->weight('medium')->searchable(['name', 'brand', 'model', 'serial_number'])->wrap()
                    ->description(fn (InventoryItem $record): string => trim(implode(' · ', array_filter([trim("{$record->brand} {$record->model}"), $record->serial_number ? "SN {$record->serial_number}" : null])))),
                TextColumn::make('department.name')->label('Departemen')->sortable(),
                TextColumn::make('quantity')->label('Jumlah')->formatStateUsing(fn (InventoryItem $record): string => "{$record->quantity} {$record->unit}"),
                TextColumn::make('location')->label('Lokasi')->searchable(['location', 'custodian'])
                    ->description(fn (InventoryItem $record): string => $record->custodian),
                TextColumn::make('condition')->label('Kondisi')->badge(),
                TextColumn::make('status')->label('Status')->badge(),
            ])
            ->filters([
                SelectFilter::make('department_id')->label('Departemen')->options(fn (): array => Department::query()->orderBy('name')->pluck('name', 'id')->all()),
                SelectFilter::make('category')->label('Kategori')->options(InventoryCategory::class),
                SelectFilter::make('condition')->label('Kondisi')->options(InventoryCondition::class),
                TernaryFilter::make('archived')->label('Arsip')
                    ->placeholder('Sembunyikan yang diarsipkan')->trueLabel('Hanya arsip')->falseLabel('Semua')
                    ->queries(
                        true: fn (Builder $query) => $query->where('status', InventoryStatus::Archived),
                        false: fn (Builder $query) => $query,
                        blank: fn (Builder $query) => $query->whereNot('status', InventoryStatus::Archived),
                    ),
            ])
            ->recordUrl(fn (InventoryItem $record): string => self::getUrl('view', ['record' => $record]))
            ->recordActions([
                InventoryLoanResource::createAction('lend')->label('Pinjamkan')->link()
                    ->visible(fn (InventoryItem $record): bool => InventoryItemPolicy::managesDepartment(auth()->user(), $record->department_id) && $record->isLendable() && $record->availableQuantity() > 0)
                    ->fillForm(fn (InventoryItem $record): array => ['inventory_item_id' => $record->id, 'quantity' => 1, 'start_date' => today()->toDateString()]),
                ActionGroup::make([
                    EditAction::make()->modalWidth('5xl')->mutateDataUsing(fn (array $data, InventoryItem $record): array => self::guardDepartment($data, $record)),
                    self::archiveAction(),
                ]),
            ]);
    }

    public static function archiveAction(): Action
    {
        return Action::make('archive')
            ->label('Arsipkan')
            ->icon(Heroicon::OutlinedArchiveBoxXMark)
            ->color('gray')
            ->visible(fn (InventoryItem $record): bool => $record->status !== InventoryStatus::Archived && auth()->user()->can('update', $record))
            ->requiresConfirmation()
            ->modalDescription('Barang yang diarsipkan tidak tampil di daftar dan tidak bisa dipinjam. Riwayatnya tetap tersimpan.')
            ->schema([Textarea::make('reason')->label('Alasan')->required()->maxLength(500)])
            ->action(function (InventoryItem $record, array $data): void {
                if ($record->hasOpenLoans()) {
                    Notification::make()->title('Selesaikan atau batalkan peminjaman barang ini dulu')->danger()->send();

                    return;
                }

                $record->update(['status' => InventoryStatus::Archived, 'notes' => trim(($record->notes ?? '')."\nDiarsipkan: {$data['reason']}")]);
                Notification::make()->title('Inventaris diarsipkan')->success()->send();
            });
    }

    /**
     * Kepala/Manager departemen tidak boleh memindahkan barang ke departemen lain, dan jumlah/nomor seri/departemen
     * tidak boleh berubah selama barang masih dipinjam.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public static function guardDepartment(array $data, ?InventoryItem $record = null): array
    {
        /** @var User $user */
        $user = auth()->user();

        if (! $user->isHrd()) {
            $data['department_id'] = $record?->department_id ?? $user->employee?->department_id;
        }

        if ($record !== null && $record->hasOpenLoans()
            && ((int) $data['department_id'] !== $record->department_id || (int) $data['quantity'] !== $record->quantity || ($data['serial_number'] ?? null) !== $record->serial_number)) {
            Notification::make()->title('Barang sedang dalam peminjaman')->body('Jumlah, nomor seri, dan departemen baru bisa diubah setelah peminjaman selesai.')->danger()->send();

            throw new Halt;
        }

        return $data;
    }

    /**
     * @return array<int, string>
     */
    private static function departmentOptions(): array
    {
        /** @var User $user */
        $user = auth()->user();

        return Department::query()
            ->when(! $user->isHrd(), fn (Builder $query) => $query->whereKey($user->employee?->department_id))
            ->orderBy('name')
            ->pluck('name', 'id')
            ->all();
    }

    public static function getRelations(): array
    {
        return [
            LoansRelationManager::class,
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => ManageInventoryItems::route('/'),
            'view' => ViewInventoryItem::route('/{record}'),
        ];
    }
}
