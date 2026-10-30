<?php

namespace App\Filament\Resources\StationeryRequests;

use App\Enums\StationeryRequestStatus;
use App\Filament\Resources\StationeryRequests\Pages\ListStationeryRequests;
use App\Filament\Resources\StationeryRequests\Pages\ViewStationeryRequest;
use App\Models\StationeryItem;
use App\Models\StationeryRequest;
use App\Models\StationeryRequestLine;
use App\Models\User;
use App\Services\StationeryService;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Infolists\Components\RepeatableEntry;
use Filament\Infolists\Components\RepeatableEntry\TableColumn;
use Filament\Infolists\Components\TextEntry;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use UnitEnum;

class StationeryRequestResource extends Resource
{
    protected static ?string $model = StationeryRequest::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedPencilSquare;

    protected static string|UnitEnum|null $navigationGroup = 'Aset & Umum';

    protected static ?string $modelLabel = 'bon ATK';

    protected static ?string $pluralModelLabel = 'Bon ATK';

    protected static ?string $slug = 'bon-atk';

    protected static ?string $recordTitleAttribute = 'code';

    protected static ?int $navigationSort = 20;

    /**
     * @return Builder<StationeryRequest>
     */
    public static function getEloquentQuery(): Builder
    {
        /** @var User|null $user */
        $user = auth()->user();
        $query = parent::getEloquentQuery()->with(['employee.department', 'lines.item']);

        return $user?->isHrd() ? $query : $query->where('employee_id', $user?->employee?->id ?? 0);
    }

    public static function getNavigationBadge(): ?string
    {
        if (! auth()->user()?->isHrd()) {
            return null;
        }

        $open = StationeryRequest::query()->where('status', StationeryRequestStatus::Submitted)->count();

        return $open > 0 ? (string) $open : null;
    }

    public static function getNavigationBadgeTooltip(): ?string
    {
        return 'Bon baru yang perlu disiapkan';
    }

    public static function infolist(Schema $schema): Schema
    {
        return $schema->components([
            Section::make()->columns(4)->columnSpanFull()->schema([
                TextEntry::make('employee.name')->label('Pemohon')
                    ->helperText(fn (StationeryRequest $record): string => $record->employee->nik.' · '.($record->employee->department?->name ?? '')),
                TextEntry::make('status')->label('Status')->badge(),
                TextEntry::make('service_date')->label('Jadwal layanan')->date('l, j M Y'),
                TextEntry::make('created_at')->label('Diajukan')->dateTime('j M Y H:i'),
                TextEntry::make('purpose')->label('Keperluan')->columnSpan(2),
                TextEntry::make('receiver_name')->label('Diterima oleh')->placeholder('-')
                    ->helperText(fn (StationeryRequest $record): ?string => $record->issued_at?->translatedFormat('j M Y H:i')),
                TextEntry::make('note')->label('Catatan')->placeholder('-'),
            ]),
            Section::make('Barang')->columnSpanFull()->schema([
                RepeatableEntry::make('lines')->hiddenLabel()->table([
                    TableColumn::make('Barang'),
                    TableColumn::make('Diminta'),
                    TableColumn::make('Diserahkan'),
                ])->schema([
                    TextEntry::make('item.name')->helperText(fn (StationeryRequestLine $record): ?string => $record->item->specification),
                    TextEntry::make('quantity')->formatStateUsing(fn (StationeryRequestLine $record): string => "{$record->quantity} {$record->item->unit}"),
                    TextEntry::make('issued_quantity')->placeholder('-')
                        ->formatStateUsing(fn (StationeryRequestLine $record): string => "{$record->issued_quantity} {$record->item->unit}"),
                ]),
            ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('created_at', 'desc')
            ->emptyStateHeading('Belum ada bon ATK')
            ->emptyStateIcon(Heroicon::OutlinedPencilSquare)
            ->columns([
                TextColumn::make('code')->label('No. bon')->searchable(),
                TextColumn::make('employee.name')->label('Pemohon')->searchable()
                    ->description(fn (StationeryRequest $record): string => $record->employee->department?->name ?? ''),
                TextColumn::make('items')->label('Barang')->wrap()
                    ->state(fn (StationeryRequest $record): string => $record->lines->map(fn (StationeryRequestLine $line): string => "{$line->item->name} ×{$line->quantity}")->implode(', ')),
                TextColumn::make('service_date')->label('Jadwal')->date('D, j M'),
                TextColumn::make('status')->label('Status')->badge(),
            ])
            ->filters([
                SelectFilter::make('status')->label('Status')->options(StationeryRequestStatus::class),
            ])
            ->recordUrl(fn (StationeryRequest $record): string => self::getUrl('view', ['record' => $record]));
    }

    public static function submitAction(): Action
    {
        return Action::make('submit')
            ->label('Ajukan bon ATK')
            ->icon(Heroicon::OutlinedPencilSquare)
            ->modalWidth('2xl')
            ->visible(fn (): bool => auth()->user()->can('create', StationeryRequest::class))
            ->modalDescription(fn (): string => 'Barang diserahkan setiap hari '.StationeryService::serviceDayName().'.')
            ->schema([
                TextInput::make('purpose')->label('Keperluan')->required()->minLength(5)->maxLength(255)->placeholder('Contoh: Kebutuhan administrasi gudang bulan November'),
                Repeater::make('lines')->label('Barang')->required()->minItems(1)->maxItems(StationeryService::MAX_LINES)
                    ->defaultItems(1)->addActionLabel('Tambah barang')->columns(4)->reorderable(false)
                    ->schema([
                        Select::make('stationery_item_id')->label('Barang')->required()->searchable()->columnSpan(3)->distinct()
                            ->options(fn (): array => self::catalogOptions()),
                        TextInput::make('quantity')->label('Jumlah')->integer()->minValue(1)->maxValue(10_000)->default(1)->required(),
                    ]),
            ])
            ->action(function (array $data, StationeryService $service, Action $action): void {
                /** @var User $user */
                $user = auth()->user();
                $request = $service->submit($user->employee, $data['purpose'], array_values($data['lines']), $user);

                Notification::make()->title("Bon {$request->code} terkirim")->body('Diserahkan '.$request->service_date->translatedFormat('l, j F').'.')->success()->send();
                $action->redirect(self::getUrl('view', ['record' => $request]));
            });
    }

    /**
     * @return array<int, Action>
     */
    public static function workflowActions(): array
    {
        $service = fn (): StationeryService => app(StationeryService::class);
        $done = fn (string $title) => Notification::make()->title($title)->success()->send();
        $processor = fn (): bool => StationeryService::isProcessor(auth()->user());

        return [
            Action::make('prepare')->label('Siapkan')->icon(Heroicon::OutlinedClipboardDocumentCheck)->color('primary')
                ->visible(fn (StationeryRequest $record): bool => $processor() && $record->status === StationeryRequestStatus::Submitted)
                ->requiresConfirmation()->modalDescription('Tandai bahwa barang sudah disiapkan untuk diserahkan pada hari layanan.')
                ->action(function (StationeryRequest $record) use ($service, $done): void {
                    $service()->prepare($record, auth()->user());
                    $done('Bon disiapkan');
                }),
            Action::make('issue')->label('Serahkan')->icon(Heroicon::OutlinedHandRaised)->color('success')
                ->visible(fn (StationeryRequest $record): bool => $processor() && $record->status === StationeryRequestStatus::Prepared)
                ->disabled(fn (StationeryRequest $record): bool => ! $service()->canIssueToday($record))
                ->tooltip(fn (StationeryRequest $record): ?string => $service()->canIssueToday($record) ? null : 'Penyerahan dicatat pada hari '.StationeryService::serviceDayName().', mulai '.$record->service_date->translatedFormat('j M'))
                ->fillForm(fn (StationeryRequest $record): array => [
                    'receiver_name' => $record->employee->name,
                    'issued' => $record->lines->mapWithKeys(fn (StationeryRequestLine $line): array => [$line->id => $line->quantity])->all(),
                ])
                ->schema(fn (StationeryRequest $record): array => [
                    TextInput::make('receiver_name')->label('Nama penerima')->required()->maxLength(150),
                    Section::make('Jumlah diserahkan')->columns(2)->schema($record->lines->map(fn (StationeryRequestLine $line): TextInput => TextInput::make("issued.{$line->id}")
                        ->label("{$line->item->name} (diminta {$line->quantity} {$line->item->unit})")
                        ->integer()->minValue(0)->maxValue($line->quantity)->required())->all()),
                    Textarea::make('note')->label('Catatan')->helperText('Wajib bila ada yang diserahkan kurang dari permintaan.')->maxLength(255),
                ])
                ->action(function (StationeryRequest $record, array $data) use ($service, $done): void {
                    $service()->issue($record, auth()->user(), $data['receiver_name'], $data['issued'] ?? [], $data['note'] ?? null);
                    $done('ATK diserahkan');
                }),
            Action::make('reject')->label('Tolak')->icon(Heroicon::OutlinedXMark)->color('danger')
                ->visible(fn (StationeryRequest $record): bool => $processor() && $record->isOpen())
                ->schema([Textarea::make('note')->label('Alasan')->required()->minLength(5)->maxLength(255)])
                ->action(function (StationeryRequest $record, array $data) use ($service, $done): void {
                    $service()->reject($record, auth()->user(), $data['note']);
                    $done('Bon ditolak, stok dikembalikan');
                }),
            Action::make('cancel')->label('Batalkan')->icon(Heroicon::OutlinedNoSymbol)->color('gray')
                ->visible(fn (StationeryRequest $record): bool => $service()->canCancel($record, auth()->user()))
                ->requiresConfirmation()
                ->action(function (StationeryRequest $record) use ($service, $done): void {
                    $service()->cancel($record, auth()->user());
                    $done('Bon dibatalkan');
                }),
        ];
    }

    /**
     * Katalog ATK cabang karyawan yang aktif dan masih ada stoknya.
     *
     * @return array<int, string>
     */
    private static function catalogOptions(): array
    {
        return StationeryItem::query()
            ->where('is_active', true)
            ->where('branch_id', auth()->user()->employee?->branch_id ?? 0)
            ->where('stock', '>', 0)
            ->orderBy('name')
            ->get()
            ->mapWithKeys(fn (StationeryItem $item): array => [$item->id => trim("{$item->name} {$item->specification}")." (stok {$item->stock} {$item->unit})"])
            ->all();
    }

    public static function getPages(): array
    {
        return [
            'index' => ListStationeryRequests::route('/'),
            'view' => ViewStationeryRequest::route('/{record}'),
        ];
    }
}
