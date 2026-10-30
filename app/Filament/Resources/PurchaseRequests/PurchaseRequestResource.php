<?php

namespace App\Filament\Resources\PurchaseRequests;

use App\Enums\PurchaseCategory;
use App\Enums\PurchaseStatus;
use App\Enums\RepairMethod;
use App\Enums\RepairTicketStatus;
use App\Filament\Resources\PurchaseRequests\Pages\ListPurchaseRequests;
use App\Filament\Resources\PurchaseRequests\Pages\ViewPurchaseRequest;
use App\Filament\Resources\RepairTickets\RepairTicketResource;
use App\Models\Attachment;
use App\Models\PurchaseRequest;
use App\Models\PurchaseRequestLine;
use App\Models\RepairTicket;
use App\Models\User;
use App\Policies\PurchaseRequestPolicy;
use App\Services\PurchaseService;
use App\Services\RepairTicketService;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Infolists\Components\RepeatableEntry;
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
use Illuminate\Http\UploadedFile;
use UnitEnum;

class PurchaseRequestResource extends Resource
{
    protected static ?string $model = PurchaseRequest::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedShoppingCart;

    protected static string|UnitEnum|null $navigationGroup = 'Aset & Umum';

    protected static ?string $modelLabel = 'purchase';

    protected static ?string $pluralModelLabel = 'Purchase';

    protected static ?string $slug = 'purchase';

    protected static ?string $recordTitleAttribute = 'code';

    protected static ?int $navigationSort = 31;

    /**
     * @return Builder<PurchaseRequest>
     */
    public static function getEloquentQuery(): Builder
    {
        /** @var User|null $user */
        $user = auth()->user();
        $query = parent::getEloquentQuery()->with(['requester', 'department', 'lines']);

        if ($user !== null && PurchaseRequestPolicy::seesAll($user)) {
            return $query;
        }

        $employeeId = $user?->employee?->id ?? 0;
        $visibleTickets = RepairTicketResource::getEloquentQuery()->select('repair_tickets.id');

        return $query->where(fn (Builder $query) => $query
            ->where('requester_employee_id', $employeeId)
            ->orWhere('supervisor_employee_id', $employeeId)
            ->orWhere('final_approver_employee_id', $employeeId)
            ->orWhereIn('repair_ticket_id', $visibleTickets));
    }

    public static function getNavigationBadge(): ?string
    {
        /** @var User|null $user */
        $user = auth()->user();
        $employeeId = $user?->employee?->id;

        if ($user === null || $employeeId === null) {
            return null;
        }

        $count = PurchaseRequest::query()->where(fn (Builder $query) => $query
            ->where(fn (Builder $query) => $query->where('status', PurchaseStatus::AwaitingSupervisor)->where('supervisor_employee_id', $employeeId))
            ->orWhere(fn (Builder $query) => $query->where('status', PurchaseStatus::AwaitingDirector)->where('final_approver_employee_id', $employeeId))
            ->when(PurchaseService::isProcessor($user), fn (Builder $query) => $query->orWhereIn('status', PurchaseStatus::inProcurement())))
            ->count();

        return $count > 0 ? (string) $count : null;
    }

    public static function getNavigationBadgeTooltip(): ?string
    {
        return 'Menunggu tindakan Anda';
    }

    public static function infolist(Schema $schema): Schema
    {
        $rupiah = fn (?int $state): string => RepairTicketService::rupiah($state);

        return $schema->components([
            Section::make('Pengajuan')->columns(3)->columnSpanFull()->schema([
                TextEntry::make('requester.name')->label('Pemohon')
                    ->helperText(fn (PurchaseRequest $record): string => ($record->department?->name ?? '-').' · '.$record->created_at->translatedFormat('j M Y')),
                TextEntry::make('needed_date')->label('Dibutuhkan')->date('j M Y')
                    ->helperText(fn (PurchaseRequest $record): ?string => $record->is_urgent ? 'Mendesak' : null),
                TextEntry::make('status')->label('Status')->badge(),
                TextEntry::make('purpose')->label('Tujuan kebutuhan')->columnSpan(2),
                TextEntry::make('delivery_location')->label('Lokasi penerimaan'),
                TextEntry::make('vendor_suggestion')->label('Saran vendor')->placeholder('-')
                    ->url(fn (PurchaseRequest $record): ?string => $record->vendor_url, shouldOpenInNewTab: true),
                TextEntry::make('repairTicket.code')->label('Tiket perbaikan')->placeholder('-')
                    ->url(fn (PurchaseRequest $record): ?string => $record->repair_ticket_id ? RepairTicketResource::getUrl('view', ['record' => $record->repair_ticket_id]) : null),
                TextEntry::make('total')->label('Estimasi total')->formatStateUsing($rupiah)->weight('bold')
                    ->helperText(fn (PurchaseRequest $record): ?string => $record->extra_cost > 0 ? 'Termasuk biaya lain '.RepairTicketService::rupiah($record->extra_cost) : null),
            ]),
            Section::make('Barang')->columnSpanFull()->schema([
                RepeatableEntry::make('lines')->hiddenLabel()->columns(4)->schema([
                    TextEntry::make('name')->label('Barang')->weight('medium')
                        ->helperText(fn (PurchaseRequestLine $record): string => $record->category->getLabel().($record->specification ? ' · '.$record->specification : '')),
                    TextEntry::make('quantity')->label('Jumlah')->formatStateUsing(fn (PurchaseRequestLine $record): string => rtrim(rtrim($record->quantity, '0'), '.').' '.$record->unit),
                    TextEntry::make('unit_price')->label('Harga satuan')->formatStateUsing($rupiah),
                    TextEntry::make('total')->label('Subtotal')->formatStateUsing($rupiah),
                ]),
            ]),
            Section::make('Persetujuan')->columns(3)->columnSpanFull()->schema([
                TextEntry::make('supervisor.name')->label('Diketahui atasan')
                    ->helperText(fn (PurchaseRequest $record): string => $record->supervisor_decided_at?->translatedFormat('j M Y H:i') ?? ($record->supervisor_employee_id === $record->final_approver_employee_id ? 'Atasan langsung sekaligus penyetuju' : 'Belum')),
                TextEntry::make('finalApprover.name')->label('Penyetuju biaya (GM/Direksi)')
                    ->helperText(fn (PurchaseRequest $record): string => $record->approved_at?->translatedFormat('j M Y H:i') ?? 'Belum'),
                TextEntry::make('decision_note')->label('Catatan keputusan')->placeholder('-'),
            ]),
            Section::make('Tindak lanjut HRD/GA')->columns(3)->columnSpanFull()
                ->visible(fn (PurchaseRequest $record): bool => $record->supplier !== null)
                ->schema([
                    TextEntry::make('supplier')->label('Pemasok')->helperText(fn (PurchaseRequest $record): string => 'PO '.$record->order_number),
                    TextEntry::make('actual_cost')->label('Biaya aktual')->formatStateUsing($rupiah)
                        ->helperText(fn (PurchaseRequest $record): string => 'Anggaran '.RepairTicketService::rupiah($record->total)),
                    TextEntry::make('quotations')->label('Penawaran')
                        ->state(fn (PurchaseRequest $record): array => array_map(fn (array $quote): string => $quote['supplier'].': '.RepairTicketService::rupiah($quote['amount']), $record->quotations ?? []))
                        ->listWithLineBreaks(),
                    TextEntry::make('selection_reason')->label('Alasan memilih pemasok')->columnSpanFull(),
                    TextEntry::make('received_by_name')->label('Diterima oleh')->placeholder('Belum diterima')
                        ->helperText(fn (PurchaseRequest $record): ?string => $record->received_on?->translatedFormat('j M Y')),
                    TextEntry::make('invoice_number')->label('Invoice')->placeholder('Belum dicocokkan')
                        ->helperText(fn (PurchaseRequest $record): ?string => $record->invoice_amount !== null ? RepairTicketService::rupiah($record->invoice_amount) : null),
                ]),
            Section::make('Foto & dokumen')->columnSpanFull()->schema([
                TextEntry::make('attachments')->hiddenLabel()
                    ->state(fn (PurchaseRequest $record): array => $record->attachments
                        ->map(fn (Attachment $attachment): string => '<a class="underline" target="_blank" href="'.e(route('attachments.show', $attachment)).'">'.e($attachment->original_name).'</a>')
                        ->all())
                    ->html()
                    ->listWithLineBreaks()
                    ->placeholder('Belum ada'),
            ]),
            Section::make('Riwayat')->columnSpanFull()->schema([
                RepeatableEntry::make('events')->hiddenLabel()->contained(false)->schema([
                    TextEntry::make('action')->hiddenLabel()->weight('medium')
                        ->helperText(fn ($record): string => $record->actor_name.' · '.$record->created_at->translatedFormat('j M Y H:i')),
                    TextEntry::make('note')->hiddenLabel()->placeholder('-'),
                ]),
            ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('created_at', 'desc')
            ->emptyStateHeading('Belum ada purchase')
            ->emptyStateDescription('Ajukan pembelian barang nonbahan baku: peralatan kantor, IT, suku cadang, atau perlengkapan operasional.')
            ->emptyStateIcon(Heroicon::OutlinedShoppingCart)
            ->columns([
                TextColumn::make('code')->label('No.')->searchable()
                    ->description(fn (PurchaseRequest $record): string => $record->created_at->translatedFormat('j M Y')),
                TextColumn::make('purpose')->label('Kebutuhan')->weight('medium')->searchable()->wrap()->limit(60)
                    ->description(fn (PurchaseRequest $record): string => $record->lines->pluck('name')->join(', ')),
                TextColumn::make('requester.name')->label('Pemohon')->searchable()
                    ->description(fn (PurchaseRequest $record): ?string => $record->department?->name),
                TextColumn::make('total')->label('Estimasi')->sortable()->formatStateUsing(fn (int $state): string => RepairTicketService::rupiah($state)),
                TextColumn::make('status')->label('Status')->badge()
                    ->description(fn (PurchaseRequest $record): ?string => $record->is_urgent ? 'Mendesak' : null),
            ])
            ->filters([
                SelectFilter::make('status')->label('Status')->options(PurchaseStatus::class),
            ])
            ->recordUrl(fn (PurchaseRequest $record): string => self::getUrl('view', ['record' => $record]));
    }

    public static function submitAction(): Action
    {
        return Action::make('create')
            ->label('Ajukan purchase')
            ->icon(Heroicon::OutlinedShoppingCart)
            ->modalHeading('Pengajuan pembelian nonbahan baku')
            ->modalDescription('Diketahui atasan Anda, lalu disetujui GM/Direksi sebelum diproses HRD/GA.')
            ->modalWidth('5xl')
            ->schema([
                Grid::make(3)->schema([
                    TextInput::make('purpose')->label('Tujuan kebutuhan')->required()->minLength(5)->maxLength(255)->columnSpan(2),
                    DatePicker::make('needed_date')->label('Dibutuhkan tanggal')->minDate(today())->default(today()->addWeek())->required(),
                    TextInput::make('delivery_location')->label('Lokasi penerimaan')->required()->minLength(3)->maxLength(255),
                    TextInput::make('vendor_suggestion')->label('Saran vendor (opsional)')->maxLength(255),
                    TextInput::make('vendor_url')->label('Tautan produk (opsional)')->url()->maxLength(255),
                    Select::make('repair_ticket_id')->label('Untuk tiket perbaikan (opsional)')
                        ->options(fn (): array => self::linkableTicketOptions())
                        ->helperText('Hanya tiket yang diputuskan Maintenance untuk pengadaan.'),
                    TextInput::make('extra_cost')->label('Ongkir/pemasangan/biaya lain')->prefix('Rp')->integer()->minValue(0)->default(0),
                    Toggle::make('is_urgent')->label('Mendesak')->inline(false),
                ]),
                Repeater::make('lines')->label('Barang')->required()->minItems(1)->maxItems(PurchaseService::MAX_LINES)
                    ->defaultItems(1)->addActionLabel('Tambah barang')->columns(6)->reorderable(false)
                    ->schema([
                        TextInput::make('name')->label('Nama barang')->required()->minLength(2)->maxLength(255)->columnSpan(2),
                        Select::make('category')->label('Kategori')->options(PurchaseCategory::class)->required()->columnSpan(2),
                        TextInput::make('quantity')->label('Jumlah')->numeric()->minValue(0.01)->default(1)->required(),
                        TextInput::make('unit')->label('Satuan')->required()->maxLength(30)->default('unit'),
                        TextInput::make('specification')->label('Spesifikasi')->maxLength(255)->columnSpan(4),
                        TextInput::make('unit_price')->label('Harga satuan')->prefix('Rp')->integer()->minValue(0)->required()->columnSpan(2),
                    ]),
                FileUpload::make('photos')->label('Foto/penawaran produk (opsional)')
                    ->multiple()->maxFiles(PurchaseService::MAX_PHOTOS)->maxSize(2048)->image()->storeFiles(false),
            ])
            ->action(function (array $data, PurchaseService $service, Action $action): void {
                $purchase = $service->submit([...$data, 'lines' => array_values($data['lines'])], self::uploaded($data), auth()->user());
                Notification::make()->title("Purchase {$purchase->code} diajukan")
                    ->body('Menunggu '.($purchase->status === PurchaseStatus::AwaitingSupervisor ? $purchase->supervisor->name : $purchase->finalApprover->name).'.')
                    ->success()->send();
                $action->redirect(self::getUrl('view', ['record' => $purchase]));
            });
    }

    /**
     * @return array<int, Action>
     */
    public static function workflowActions(): array
    {
        $note = fn (string $label, bool $required = true): Textarea => Textarea::make('note')->label($label)->required($required)->minLength($required ? 3 : 0)->maxLength(1000);
        $service = fn (): PurchaseService => app(PurchaseService::class);
        $done = fn (string $title) => Notification::make()->title($title)->success()->send();
        $user = fn (): User => auth()->user();

        return [
            Action::make('approve')
                ->label(fn (PurchaseRequest $record): string => $record->status === PurchaseStatus::AwaitingSupervisor ? 'Ketahui' : 'Setujui biaya')
                ->icon(Heroicon::OutlinedCheck)->color('success')
                ->visible(fn (PurchaseRequest $record): bool => $service()->canDecide($record, $user()))
                ->schema([$note('Catatan (opsional)', false)])
                ->action(function (PurchaseRequest $record, array $data) use ($service, $done, $user): void {
                    $service()->approve($record, $user(), $data['note'] ?? null);
                    $done('Purchase disetujui');
                }),
            Action::make('reject')->label('Tolak')->icon(Heroicon::OutlinedXMark)->color('danger')
                ->visible(fn (PurchaseRequest $record): bool => $service()->canDecide($record, $user()))
                ->schema([$note('Alasan penolakan')])
                ->action(function (PurchaseRequest $record, array $data) use ($service, $done, $user): void {
                    $service()->reject($record, $user(), $data['note']);
                    $done('Purchase ditolak');
                }),
            Action::make('startProcessing')->label('Mulai proses')->icon(Heroicon::OutlinedPlay)->color('primary')
                ->visible(fn (PurchaseRequest $record): bool => $service()->canProcess($record, $user(), PurchaseStatus::Processing))
                ->schema([$note('Catatan tindak lanjut')])
                ->action(function (PurchaseRequest $record, array $data) use ($service, $done, $user): void {
                    $service()->startProcessing($record, $user(), $data['note']);
                    $done('Purchase diproses');
                }),
            Action::make('order')->label('Catat pemesanan (PO)')->icon(Heroicon::OutlinedDocumentText)->color('primary')
                ->visible(fn (PurchaseRequest $record): bool => $service()->canProcess($record, $user(), PurchaseStatus::Ordered))
                ->modalWidth('3xl')
                ->modalDescription(fn (PurchaseRequest $record): string => 'Anggaran disetujui '.RepairTicketService::rupiah($record->total).'. Biaya aktual tidak boleh melebihinya.')
                ->schema([
                    Repeater::make('quotations')->label('Penawaran pemasok')->required()->minItems(1)->maxItems(PurchaseService::MAX_QUOTATIONS)
                        ->defaultItems(1)->addActionLabel('Tambah penawaran')->columns(2)->reorderable(false)
                        ->schema([
                            TextInput::make('supplier')->label('Pemasok')->required()->maxLength(255),
                            TextInput::make('amount')->label('Nominal')->prefix('Rp')->integer()->minValue(1)->required(),
                        ]),
                    Grid::make(3)->schema([
                        TextInput::make('supplier')->label('Pemasok terpilih')->required()->maxLength(255),
                        TextInput::make('order_number')->label('Nomor PO/pesanan')->required()->maxLength(100),
                        TextInput::make('actual_cost')->label('Biaya aktual')->prefix('Rp')->integer()->minValue(1)->required(),
                    ]),
                    TextInput::make('selection_reason')->label('Alasan memilih pemasok')->required()->minLength(5)->maxLength(255),
                    $note('Catatan'),
                ])
                ->action(function (PurchaseRequest $record, array $data) use ($service, $done, $user): void {
                    $service()->order($record, $user(), $data);
                    $done('Pemesanan dicatat');
                }),
            Action::make('receive')->label('Catat barang diterima')->icon(Heroicon::OutlinedInboxArrowDown)->color('primary')
                ->visible(fn (PurchaseRequest $record): bool => $service()->canProcess($record, $user(), PurchaseStatus::Received))
                ->modalDescription('Catat hanya bila semua barang sudah diterima lengkap sesuai pesanan.')
                ->schema([
                    TextInput::make('receiver')->label('Nama penerima')->required()->minLength(3)->maxLength(255),
                    DatePicker::make('received_on')->label('Tanggal diterima')->maxDate(today())->default(today())->required(),
                    $note('Kondisi barang saat diterima'),
                ])
                ->action(function (PurchaseRequest $record, array $data) use ($service, $done, $user): void {
                    $service()->receive($record, $user(), $data['receiver'], (string) $data['received_on'], $data['note']);
                    $done('Penerimaan barang dicatat');
                }),
            Action::make('complete')->label('Cocokkan invoice & selesai')->icon(Heroicon::OutlinedCheckBadge)->color('success')
                ->visible(fn (PurchaseRequest $record): bool => $service()->canProcess($record, $user(), PurchaseStatus::Completed))
                ->modalDescription(fn (PurchaseRequest $record): string => 'Nominal invoice harus sama dengan PO: '.RepairTicketService::rupiah($record->actual_cost).'.')
                ->schema([
                    Grid::make(2)->schema([
                        TextInput::make('invoice_number')->label('Nomor invoice')->required()->minLength(3)->maxLength(100),
                        TextInput::make('invoice_amount')->label('Nominal invoice')->prefix('Rp')->integer()->minValue(1)->required(),
                    ]),
                    $note('Catatan', false),
                    FileUpload::make('photos')->label('Foto invoice (opsional)')
                        ->multiple()->maxFiles(PurchaseService::MAX_PHOTOS)->maxSize(2048)->image()->storeFiles(false),
                ])
                ->action(function (PurchaseRequest $record, array $data) use ($service, $done, $user): void {
                    $service()->complete($record, $user(), $data['invoice_number'], $data['invoice_amount'], (string) ($data['note'] ?? ''), self::uploaded($data));
                    $done('Purchase selesai');
                }),
            Action::make('cancel')->label('Batalkan')->icon(Heroicon::OutlinedNoSymbol)->color('gray')
                ->visible(fn (PurchaseRequest $record): bool => $service()->canCancel($record, $user()))
                ->schema([$note('Alasan pembatalan')])
                ->action(function (PurchaseRequest $record, array $data) use ($service, $done, $user): void {
                    $service()->cancel($record, $user(), $data['note']);
                    $done('Purchase dibatalkan');
                }),
        ];
    }

    /**
     * @return array<int, string>
     */
    private static function linkableTicketOptions(): array
    {
        return RepairTicketResource::getEloquentQuery()
            ->where('method', RepairMethod::Procurement)
            ->where('status', RepairTicketStatus::AwaitingProcurement)
            ->with('purchases')
            ->get()
            ->filter(fn (RepairTicket $ticket): bool => $ticket->activePurchase() === null)
            ->mapWithKeys(fn (RepairTicket $ticket): array => [$ticket->id => "{$ticket->code} · {$ticket->asset_name}"])
            ->all();
    }

    /**
     * @param  array<string, mixed>  $data
     * @return list<UploadedFile>
     */
    private static function uploaded(array $data): array
    {
        return array_values(array_filter((array) ($data['photos'] ?? []), fn ($file): bool => $file instanceof UploadedFile));
    }

    public static function getPages(): array
    {
        return [
            'index' => ListPurchaseRequests::route('/'),
            'view' => ViewPurchaseRequest::route('/{record}'),
        ];
    }
}
