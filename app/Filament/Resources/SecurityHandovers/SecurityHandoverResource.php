<?php

namespace App\Filament\Resources\SecurityHandovers;

use App\Enums\SecurityHandoverStatus;
use App\Enums\SecurityItemCondition;
use App\Filament\Resources\SecurityHandovers\Pages\ListSecurityHandovers;
use App\Filament\Resources\SecurityHandovers\Pages\ViewSecurityHandover;
use App\Models\SecurityGuard;
use App\Models\SecurityHandover;
use App\Models\Shift;
use App\Models\User;
use App\Services\SecurityHandoverService;
use BackedEnum;
use Carbon\CarbonImmutable;
use Filament\Actions\Action;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Repeater\TableColumn;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\TimePicker;
use Filament\Infolists\Components\RepeatableEntry;
use Filament\Infolists\Components\RepeatableEntry\TableColumn as EntryColumn;
use Filament\Infolists\Components\TextEntry;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use UnitEnum;

/**
 * Buku jaga dan serah terima tugas security pihak ketiga, pengganti buku mutasi di pos.
 */
class SecurityHandoverResource extends Resource
{
    protected static ?string $model = SecurityHandover::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedArrowsRightLeft;

    protected static string|UnitEnum|null $navigationGroup = 'Absensi';

    protected static ?string $navigationLabel = 'Serah Terima Jaga';

    protected static ?string $modelLabel = 'buku jaga';

    protected static ?string $pluralModelLabel = 'Serah Terima Jaga';

    protected static ?string $slug = 'serah-terima';

    protected static ?int $navigationSort = 42;

    public static function getNavigationBadge(): ?string
    {
        $user = auth()->user();
        $waiting = $user === null ? 0 : SecurityHandoverService::visibleTo(SecurityHandover::query(), $user)->where('status', SecurityHandoverStatus::HandedOver)->count();

        return $waiting > 0 ? (string) $waiting : null;
    }

    public static function getNavigationBadgeTooltip(): ?string
    {
        return 'Menunggu diterima';
    }

    public static function getEloquentQuery(): Builder
    {
        return SecurityHandoverService::visibleTo(parent::getEloquentQuery(), auth()->user())
            ->with(['guards', 'branch', 'handedOverBy', 'receivedBy', 'acknowledgedBy'])
            ->withCount('entries');
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('starts_at', 'desc')
            ->emptyStateHeading('Belum ada buku jaga')
            ->emptyStateDescription('Petugas security membuka buku jaga di awal shift dari tombol "Mulai buku jaga", atau dengan menerima tugas dari shift sebelumnya.')
            ->columns([
                TextColumn::make('work_date')->label('Tanggal')->date('D, j M Y')->sortable()
                    ->description(fn (SecurityHandover $record): string => $record->code),
                TextColumn::make('shift_name')->label('Shift')
                    ->description(fn (SecurityHandover $record): string => $record->starts_at->format('H:i').' - '.$record->ends_at->format('H:i').($record->branch !== null ? ' · '.$record->branch->name : '')),
                TextColumn::make('guards.name')->label('Petugas jaga')->listWithLineBreaks()->limitList(3),
                TextColumn::make('entries_count')->label('Kegiatan')->suffix(' catatan')
                    ->description(fn (SecurityHandover $record): ?string => $record->itemIssues() > 0 ? $record->itemIssues().' barang bermasalah' : null),
                TextColumn::make('status')->label('Status')->badge()
                    ->description(fn (SecurityHandover $record): ?string => match (true) {
                        $record->received_at !== null => 'Diterima '.$record->receivedBy?->name,
                        $record->handed_over_at !== null => 'Diserahkan '.$record->handed_over_at->format('H:i'),
                        default => null,
                    }),
                TextColumn::make('acknowledged_at')->label('Mengetahui')->badge()
                    ->state(fn (SecurityHandover $record): string => $record->acknowledgedBy?->name ?? 'Belum')
                    ->color(fn (SecurityHandover $record): string => $record->acknowledged_at !== null ? 'success' : 'gray'),
            ])
            ->filters([
                SelectFilter::make('status')->label('Status')->options(SecurityHandoverStatus::class),
                SelectFilter::make('branch_id')->label('Lokasi')->relationship('branch', 'name'),
            ])
            ->recordActions([
                ViewAction::make()->label('Buka'),
            ]);
    }

    public static function infolist(Schema $schema): Schema
    {
        return $schema
            ->columns(3)
            ->components([
                Section::make('Petugas jaga')
                    ->icon(Heroicon::OutlinedUserGroup)
                    ->columnSpan(2)
                    ->columns(3)
                    ->schema([
                        TextEntry::make('work_date')->label('Hari / tanggal')->date('l, j F Y'),
                        TextEntry::make('shift_name')->label('Shift')
                            ->formatStateUsing(fn (SecurityHandover $record): string => $record->shift_name.' · '.$record->starts_at->format('H:i').' - '.$record->ends_at->format('H:i')),
                        TextEntry::make('status')->label('Status')->badge(),
                        RepeatableEntry::make('guards')->hiddenLabel()->columnSpanFull()
                            ->table([
                                EntryColumn::make('Nama petugas'),
                                EntryColumn::make('No. ID'),
                                EntryColumn::make('Vendor'),
                            ])
                            ->schema([
                                TextEntry::make('name'),
                                TextEntry::make('guard_code'),
                                TextEntry::make('vendor_name'),
                            ]),
                    ]),
                Section::make('Serah terima')
                    ->icon(Heroicon::OutlinedPencilSquare)
                    ->columnSpan(1)
                    ->schema([
                        TextEntry::make('handed_over_by')->label('Menyerahkan')
                            ->state(fn (SecurityHandover $record): string => $record->handedOverBy?->name ?? 'Belum diserahkan')
                            ->helperText(fn (SecurityHandover $record): ?string => $record->handed_over_at?->translatedFormat('j M Y H:i')),
                        TextEntry::make('received_by')->label('Menerima')
                            ->state(fn (SecurityHandover $record): string => $record->receivedBy?->name ?? 'Belum diterima')
                            ->helperText(fn (SecurityHandover $record): ?string => $record->received_at === null ? null : $record->received_at->translatedFormat('j M Y H:i').($record->receive_note !== null ? ' · '.$record->receive_note : '')),
                        TextEntry::make('acknowledged_by')->label('Mengetahui (Danru / HRD)')
                            ->state(fn (SecurityHandover $record): string => $record->acknowledgedBy?->name ?? 'Belum')
                            ->helperText(fn (SecurityHandover $record): ?string => $record->acknowledged_at?->translatedFormat('j M Y H:i')),
                    ]),
                Section::make('Barang inventaris pos')
                    ->icon(Heroicon::OutlinedArchiveBox)
                    ->columnSpanFull()
                    ->schema([
                        RepeatableEntry::make('items')->hiddenLabel()
                            ->placeholder('Belum ada barang. HRD atau Danru bisa mengisi daftar di menu Barang Pos Jaga.')
                            ->table([
                                EntryColumn::make('Barang'),
                                EntryColumn::make('Jumlah'),
                                EntryColumn::make('Keterangan'),
                                EntryColumn::make('Catatan'),
                            ])
                            ->schema([
                                TextEntry::make('name'),
                                TextEntry::make('quantity'),
                                TextEntry::make('condition')->badge()
                                    ->formatStateUsing(fn (?string $state): string => SecurityItemCondition::tryFrom((string) $state)?->getLabel() ?? '-')
                                    ->color(fn (?string $state): string => SecurityItemCondition::tryFrom((string) $state)?->getColor() ?? 'gray'),
                                TextEntry::make('note')->placeholder('-'),
                            ]),
                    ]),
                Section::make('Uraian kegiatan')
                    ->icon(Heroicon::OutlinedClipboardDocumentList)
                    ->columnSpanFull()
                    ->schema([
                        RepeatableEntry::make('entries')->hiddenLabel()
                            ->placeholder('Belum ada kegiatan dicatat.')
                            ->table([
                                EntryColumn::make('Jam')->width('8rem'),
                                EntryColumn::make('Uraian kegiatan'),
                                EntryColumn::make('Ket.')->width('14rem'),
                            ])
                            ->schema([
                                TextEntry::make('occurred_at')->dateTime('H:i')->weight('medium'),
                                TextEntry::make('description'),
                                TextEntry::make('note')->placeholder('-')
                                    ->helperText(fn ($record): ?string => $record?->recordedBy?->name),
                            ]),
                        TextEntry::make('summary')->label('Situasi saat diserahkan')->placeholder('Belum diserahkan'),
                    ]),
            ]);
    }

    /**
     * @return array<int, string>
     */
    public static function shiftOptions(): array
    {
        return app(SecurityHandoverService::class)->securityShifts()
            ->mapWithKeys(fn ($shift): array => [$shift->id => $shift->name.' ('.substr($shift->start_time, 0, 5).' - '.substr($shift->end_time, 0, 5).')'])
            ->all();
    }

    /**
     * @return array<int, string>
     */
    public static function branchGuardOptions(?int $branchId): array
    {
        return SecurityGuard::query()->where('is_active', true)
            ->when($branchId !== null, fn (Builder $query) => $query->where('branch_id', $branchId))
            ->orderBy('name')->get()
            ->mapWithKeys(fn (SecurityGuard $guard): array => [$guard->id => "{$guard->name} ({$guard->guard_code})"])
            ->all();
    }

    /**
     * Isian shift, tanggal, dan petugas jaga untuk membuka buku jaga (baru atau saat menerima tugas).
     *
     * @return list<mixed>
     */
    private static function dutyFields(): array
    {
        return [
            Grid::make(2)->schema([
                Select::make('shift_id')->label('Shift')->options(fn (): array => self::shiftOptions())->required()
                    ->helperText('Jam kerja shift diatur HRD di menu Shift & Jam Kerja.'),
                DatePicker::make('work_date')->label('Tanggal shift')->required()->native(false)->displayFormat('d M Y')
                    ->maxDate(today()->addDay())->minDate(today()->subDay()),
            ]),
            CheckboxList::make('guard_ids')->label('Petugas jaga')->columns(2)
                ->options(fn (): array => self::branchGuardOptions(auth()->user()->securityGuard?->branch_id))
                ->helperText('Anda otomatis tercatat. Centang rekan yang jaga bersama Anda.'),
        ];
    }

    /**
     * @return array{shift_id: ?int, work_date: string, guard_ids: list<int>}
     */
    private static function dutyDefaults(): array
    {
        /** @var User $user */
        $user = auth()->user();
        $guard = $user->securityGuard;
        $service = app(SecurityHandoverService::class);
        $current = $guard === null ? null : $service->currentShiftFor($guard, CarbonImmutable::now());

        return [
            'shift_id' => $current !== null && $current['shift']->is_security ? $current['shift']->id : null,
            'work_date' => ($current['work_date'] ?? today()->toImmutable())->toDateString(),
            'guard_ids' => $current === null ? [] : $service->scheduledGuardIds($guard->branch_id, $current['shift'], $current['work_date']),
        ];
    }

    public static function startAction(): Action
    {
        return Action::make('start')
            ->label('Mulai buku jaga')
            ->icon(Heroicon::OutlinedPlay)
            ->visible(fn (): bool => auth()->user()->can('create', SecurityHandover::class)
                && app(SecurityHandoverService::class)->activeFor(auth()->user()->securityGuard?->branch_id) === null)
            ->modalHeading('Mulai buku jaga')
            ->modalDescription('Pakai ini bila tidak ada serah terima dari shift sebelumnya. Bila ada, cukup tekan "Terima tugas" di buku jaga yang diserahkan.')
            ->fillForm(fn (): array => self::dutyDefaults())
            ->schema(self::dutyFields())
            ->action(function (array $data, SecurityHandoverService $service, $livewire): void {
                $handover = $service->start(auth()->user(), Shift::query()->findOrFail($data['shift_id']), CarbonImmutable::parse($data['work_date']), $data['guard_ids'] ?? []);
                Notification::make()->title('Buku jaga dibuka')->success()->send();
                $livewire->redirect(self::getUrl('view', ['record' => $handover]));
            });
    }

    public static function addEntryAction(): Action
    {
        return Action::make('addEntry')
            ->label('Tambah kegiatan')
            ->icon(Heroicon::OutlinedPlus)
            ->visible(fn (SecurityHandover $record): bool => $record->isOpen())
            ->modalHeading('Catat kegiatan')
            ->modalWidth('lg')
            ->fillForm(fn (): array => ['time' => now()->format('H:i')])
            ->schema([
                TimePicker::make('time')->label('Jam')->seconds(false)->required(),
                Textarea::make('description')->label('Uraian kegiatan')->required()->minLength(5)->maxLength(1000)->rows(3)
                    ->placeholder('Contoh: Patroli area, situasi aman kondusif, nihil temuan negatif.'),
                TextInput::make('note')->label('Keterangan (boleh kosong)')->maxLength(255),
            ])
            ->action(function (SecurityHandover $record, array $data, SecurityHandoverService $service): void {
                $service->addEntry($record, auth()->user(), self::timeWithinShift($record, $data['time']), $data['description'], $data['note'] ?? null);
                Notification::make()->title('Kegiatan dicatat')->success()->send();
            });
    }

    public static function itemsAction(): Action
    {
        return Action::make('items')
            ->label('Periksa barang')
            ->icon(Heroicon::OutlinedArchiveBox)
            ->color('gray')
            ->visible(fn (SecurityHandover $record): bool => $record->isOpen())
            ->modalHeading('Barang inventaris pos')
            ->modalDescription('Periksa jumlah dan kondisi setiap barang. Barang yang rusak atau hilang wajib diberi keterangan.')
            ->modalWidth('4xl')
            ->fillForm(fn (SecurityHandover $record): array => ['items' => $record->items])
            ->schema([
                Repeater::make('items')->hiddenLabel()->addActionLabel('Tambah barang')->reorderable(false)
                    ->table([
                        TableColumn::make('Barang')->markAsRequired(),
                        TableColumn::make('Jumlah')->width('8rem'),
                        TableColumn::make('Kondisi')->width('11rem'),
                        TableColumn::make('Catatan'),
                    ])
                    ->schema([
                        TextInput::make('name')->required()->maxLength(120),
                        TextInput::make('quantity')->maxLength(30),
                        Select::make('condition')->options(SecurityItemCondition::class)->default(SecurityItemCondition::Good->value)->required()->selectablePlaceholder(false),
                        TextInput::make('note')->maxLength(255),
                    ]),
            ])
            ->action(function (SecurityHandover $record, array $data, SecurityHandoverService $service): void {
                $service->updateItems($record, array_values($data['items'] ?? []), auth()->user());
                Notification::make()->title('Kondisi barang disimpan')->success()->send();
            });
    }

    public static function handOverAction(): Action
    {
        return Action::make('handOver')
            ->label('Serahkan tugas')
            ->icon(Heroicon::OutlinedArrowRightCircle)
            ->color('warning')
            ->visible(fn (SecurityHandover $record): bool => $record->isOpen())
            ->modalHeading('Serahkan tugas ke shift berikutnya')
            ->modalDescription('Setelah diserahkan, buku jaga ini terkunci. Petugas shift berikutnya menerima dengan akunnya sendiri.')
            ->fillForm(['summary' => 'Situasi area aman kondusif, nihil temuan negatif.'])
            ->schema([
                Textarea::make('summary')->label('Situasi saat menyerahkan')->required()->minLength(5)->maxLength(1000)->rows(3),
            ])
            ->action(function (SecurityHandover $record, array $data, SecurityHandoverService $service): void {
                $service->handOver($record, auth()->user(), $data['summary']);
                Notification::make()->title('Tugas diserahkan')->body('Menunggu diterima petugas shift berikutnya.')->success()->send();
            });
    }

    public static function receiveAction(): Action
    {
        return Action::make('receive')
            ->label('Terima tugas')
            ->icon(Heroicon::OutlinedCheckCircle)
            ->color('success')
            ->visible(fn (SecurityHandover $record): bool => $record->status === SecurityHandoverStatus::HandedOver && auth()->user()->can('create', SecurityHandover::class))
            ->modalHeading(fn (SecurityHandover $record): string => 'Terima tugas dari '.$record->guardNames())
            ->modalDescription('Periksa barang dan situasi pos. Setelah diterima, buku jaga shift Anda langsung terbuka dengan kondisi barang yang sama.')
            ->fillForm(fn (): array => self::dutyDefaults())
            ->schema([
                ...self::dutyFields(),
                Textarea::make('note')->label('Catatan penerimaan (boleh kosong)')->maxLength(1000)->rows(2)
                    ->placeholder('Misalnya: lampu lalin pecah sudah dicek, HT lengkap.'),
            ])
            ->action(function (SecurityHandover $record, array $data, SecurityHandoverService $service, $livewire): void {
                $next = $service->receive($record, auth()->user(), Shift::query()->findOrFail($data['shift_id']), CarbonImmutable::parse($data['work_date']), $data['guard_ids'] ?? [], $data['note'] ?? null);
                Notification::make()->title('Tugas diterima')->body('Buku jaga shift Anda sudah dibuka.')->success()->send();
                $livewire->redirect(self::getUrl('view', ['record' => $next]));
            });
    }

    public static function acknowledgeAction(): Action
    {
        return Action::make('acknowledge')
            ->label('Mengetahui')
            ->icon(Heroicon::OutlinedEye)
            ->color('gray')
            ->requiresConfirmation()
            ->modalDescription('Tandai bahwa Anda (Danru / HRD) sudah memeriksa serah terima ini.')
            ->visible(fn (SecurityHandover $record): bool => $record->status !== SecurityHandoverStatus::Open && $record->acknowledged_at === null
                && (auth()->user()->isHrd() || SecurityHandoverService::isSquadLeader(auth()->user())))
            ->action(function (SecurityHandover $record, SecurityHandoverService $service): void {
                $service->acknowledge($record, auth()->user());
                Notification::make()->title('Ditandai mengetahui')->success()->send();
            });
    }

    /**
     * Jam kegiatan diisi tanpa tanggal; tanggalnya diambil dari giliran jaga (shift malam bisa melewati tengah malam).
     */
    public static function timeWithinShift(SecurityHandover $handover, string $time): CarbonImmutable
    {
        $candidate = $handover->starts_at->startOfDay()->setTimeFromTimeString($time);

        if ($candidate->isBefore($handover->starts_at->subHours(SecurityHandoverService::EARLY_START_HOURS))) {
            $candidate = $candidate->addDay();
        }

        return $candidate;
    }

    public static function getPages(): array
    {
        return [
            'index' => ListSecurityHandovers::route('/'),
            'view' => ViewSecurityHandover::route('/{record}'),
        ];
    }
}
