<?php

namespace App\Filament\Resources\InventoryLoans;

use App\Enums\InventoryCondition;
use App\Enums\LoanStatus;
use App\Enums\PositionLevel;
use App\Filament\Resources\InventoryItems\InventoryItemResource;
use App\Filament\Resources\InventoryLoans\Pages\ListInventoryLoans;
use App\Filament\Resources\InventoryLoans\Pages\ViewInventoryLoan;
use App\Models\Attachment;
use App\Models\Employee;
use App\Models\InventoryItem;
use App\Models\InventoryLoan;
use App\Models\User;
use App\Policies\InventoryItemPolicy;
use App\Services\InventoryLoanService;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\Checkbox;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Infolists\Components\TextEntry;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\UploadedFile;
use UnitEnum;

class InventoryLoanResource extends Resource
{
    protected static ?string $model = InventoryLoan::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedArrowsRightLeft;

    protected static string|UnitEnum|null $navigationGroup = 'Aset & Umum';

    protected static ?string $modelLabel = 'peminjaman';

    protected static ?string $pluralModelLabel = 'Peminjaman Inventaris';

    protected static ?string $slug = 'peminjaman-inventaris';

    protected static ?string $recordTitleAttribute = 'code';

    protected static ?int $navigationSort = 11;

    /**
     * @return Builder<InventoryLoan>
     */
    public static function getEloquentQuery(): Builder
    {
        /** @var User|null $user */
        $user = auth()->user();
        $query = parent::getEloquentQuery()->with(['item.department', 'borrower']);

        if ($user !== null && InventoryItemPolicy::seesAll($user)) {
            return $query;
        }

        $employee = $user?->employee;

        return $query->where(fn (Builder $query) => $query
            ->whereHas('item', fn (Builder $query) => $query->where('department_id', $employee?->department_id ?? 0))
            ->orWhere('borrower_employee_id', $employee?->id ?? 0)
            ->orWhere('handover_employee_id', $employee?->id ?? 0)
            ->orWhere('approver_employee_id', $employee?->id ?? 0));
    }

    public static function getNavigationBadge(): ?string
    {
        $employeeId = auth()->user()?->employee?->id;

        if ($employeeId === null) {
            return null;
        }

        $count = InventoryLoan::query()->where(fn (Builder $query) => $query
            ->where(fn (Builder $query) => $query->where('status', LoanStatus::Pending)->where('approver_employee_id', $employeeId))
            ->orWhere(fn (Builder $query) => $query->where('status', LoanStatus::Approved)->where('handover_employee_id', $employeeId))
            ->orWhere(fn (Builder $query) => $query->where('status', LoanStatus::AwaitingReceipt)->where('borrower_employee_id', $employeeId)))
            ->count();

        return $count > 0 ? (string) $count : null;
    }

    public static function getNavigationBadgeTooltip(): ?string
    {
        return 'Menunggu tindakan Anda';
    }

    public static function infolist(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('Peminjaman')->columns(3)->columnSpanFull()->schema([
                TextEntry::make('item.name')->label('Barang')
                    ->url(fn (InventoryLoan $record): ?string => InventoryItemResource::canView($record->item) ? InventoryItemResource::getUrl('view', ['record' => $record->inventory_item_id]) : null)
                    ->helperText(fn (InventoryLoan $record): string => $record->item->code.($record->item->serial_number ? ' · SN '.$record->item->serial_number : '')),
                TextEntry::make('quantity')->label('Jumlah')->formatStateUsing(fn (InventoryLoan $record): string => "{$record->quantity} {$record->item->unit}"),
                TextEntry::make('status')->label('Status')->badge(),
                TextEntry::make('borrower.name')->label('Peminjam')->helperText(fn (InventoryLoan $record): string => $record->borrower->nik),
                TextEntry::make('handover.name')->label('Petugas penyerah'),
                TextEntry::make('approver.name')->label('Pejabat yang mengetahui'),
                TextEntry::make('period')->label('Periode')
                    ->state(fn (InventoryLoan $record): string => $record->start_date->translatedFormat('j M Y').' – '.$record->due_date->translatedFormat('j M Y'))
                    ->color(fn (InventoryLoan $record): ?string => $record->isOverdue() ? 'danger' : null)
                    ->helperText(fn (InventoryLoan $record): ?string => $record->isOverdue() ? 'Terlambat dikembalikan' : null),
                TextEntry::make('location')->label('Dipakai di'),
                TextEntry::make('accessories')->label('Kelengkapan')->placeholder('-'),
                TextEntry::make('purpose')->label('Keperluan')->columnSpanFull(),
            ]),
            Section::make('Jejak')->columns(2)->columnSpanFull()->schema([
                TextEntry::make('decision_note')->label('Catatan keputusan')->placeholder('-')
                    ->helperText(fn (InventoryLoan $record): ?string => $record->decided_at?->translatedFormat('j M Y H:i')),
                TextEntry::make('handover_note')->label('Kondisi saat diserahkan')->placeholder('Belum diserahkan')
                    ->helperText(fn (InventoryLoan $record): ?string => $record->handed_over_at?->translatedFormat('j M Y H:i')),
                TextEntry::make('receipt_method')->label('Penerimaan')->placeholder('Belum diterima')
                    ->formatStateUsing(fn (string $state): string => $state === InventoryLoan::RECEIPT_PHYSICAL ? 'Tanda terima fisik (dicatat penyerah)' : 'Dikonfirmasi peminjam')
                    ->helperText(fn (InventoryLoan $record): ?string => $record->received_at?->translatedFormat('j M Y H:i')),
                TextEntry::make('return_note')->label('Pemeriksaan pengembalian')->placeholder('Belum kembali')
                    ->formatStateUsing(fn (InventoryLoan $record): string => $record->return_condition->getLabel().': '.$record->return_note)
                    ->helperText(fn (InventoryLoan $record): ?string => $record->returned_at?->translatedFormat('j M Y H:i')),
                TextEntry::make('attachments')->label('Foto bukti')->columnSpanFull()
                    ->state(fn (InventoryLoan $record): array => $record->attachments
                        ->map(fn (Attachment $attachment): string => '<a class="underline" target="_blank" href="'.e(route('attachments.show', $attachment)).'">'.e($attachment->original_name).'</a>')
                        ->all())
                    ->html()
                    ->listWithLineBreaks()
                    ->placeholder('Belum ada'),
            ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('created_at', 'desc')
            ->emptyStateHeading('Belum ada peminjaman')
            ->emptyStateIcon(Heroicon::OutlinedArrowsRightLeft)
            ->columns([
                TextColumn::make('code')->label('No.')->searchable(),
                TextColumn::make('item.name')->label('Barang')->weight('medium')->searchable()->wrap()
                    ->description(fn (InventoryLoan $record): string => "{$record->quantity} {$record->item->unit} · {$record->item->code}"),
                TextColumn::make('borrower.name')->label('Peminjam')->searchable(),
                TextColumn::make('due_date')->label('Periode')->sortable()
                    ->formatStateUsing(fn (InventoryLoan $record): string => $record->start_date->translatedFormat('j M').' – '.$record->due_date->translatedFormat('j M Y'))
                    ->color(fn (InventoryLoan $record): ?string => $record->isOverdue() ? 'danger' : null)
                    ->description(fn (InventoryLoan $record): ?string => $record->isOverdue() ? 'Terlambat kembali' : null),
                TextColumn::make('status')->label('Status')->badge(),
            ])
            ->filters([
                SelectFilter::make('status')->label('Status')->options(LoanStatus::class),
            ])
            ->recordUrl(fn (InventoryLoan $record): string => self::getUrl('view', ['record' => $record]));
    }

    /**
     * Form pengajuan peminjaman, dipakai dari daftar peminjaman dan dari halaman barang.
     */
    public static function createAction(string $name = 'create'): Action
    {
        return Action::make($name)
            ->label('Ajukan peminjaman')
            ->icon(Heroicon::OutlinedArrowsRightLeft)
            ->modalHeading('Ajukan peminjaman inventaris')
            ->modalWidth('3xl')
            ->schema([
                Select::make('inventory_item_id')->label('Barang')->required()->searchable()->live()
                    ->options(fn (): array => self::lendableItemOptions()),
                TextInput::make('quantity')->label('Jumlah')->integer()->minValue(1)->default(1)->required()
                    ->helperText(fn (Get $get): ?string => ($item = InventoryItem::find($get('inventory_item_id'))) ? "Tersedia {$item->availableQuantity()} {$item->unit}" : null),
                Grid::make(3)->schema([
                    Select::make('borrower_employee_id')->label('Peminjam')->required()->searchable()
                        ->options(fn (): array => self::employeeOptions(Employee::query())),
                    Select::make('handover_employee_id')->label('Petugas penyerah')->required()->searchable()
                        ->helperText('Dari departemen pemilik barang.')
                        ->options(fn (Get $get): array => self::employeeOptions(Employee::query()
                            ->whereNotNull('user_id')
                            ->where('department_id', InventoryItem::find($get('inventory_item_id'))?->department_id ?? 0))),
                    Select::make('approver_employee_id')->label('Pejabat yang mengetahui')->required()->searchable()
                        ->helperText('Manager departemen pemilik, GM, atau Direksi.')
                        ->options(fn (): array => self::employeeOptions(Employee::query()
                            ->whereHas('position', fn (Builder $query) => $query->where('level', '>=', PositionLevel::Manager->value)))),
                    DatePicker::make('start_date')->label('Mulai')->default(today())->required(),
                    DatePicker::make('due_date')->label('Rencana kembali')->required()->afterOrEqual('start_date'),
                    TextInput::make('location')->label('Dipakai di')->required()->maxLength(150),
                ]),
                TextInput::make('purpose')->label('Keperluan')->required()->maxLength(255),
                TextInput::make('accessories')->label('Kelengkapan yang ikut')->placeholder('Contoh: charger, tas, mouse')->maxLength(255),
            ])
            ->action(function (array $data, InventoryLoanService $service, Action $action): void {
                $loan = $service->create($data, auth()->user());
                Notification::make()->title("Peminjaman {$loan->code} diajukan")->body('Menunggu persetujuan '.$loan->approver->name.'.')->success()->send();
                $action->redirect(self::getUrl('view', ['record' => $loan]));
            });
    }

    /**
     * @return array<int, Action>
     */
    public static function workflowActions(): array
    {
        $note = fn (string $label, bool $required = true): Textarea => Textarea::make('note')->label($label)->required($required)->minLength($required ? 5 : 0)->maxLength(1000);
        $photos = fn (string $label): FileUpload => FileUpload::make('photos')->label($label)
            ->multiple()->maxFiles(InventoryLoanService::MAX_PHOTOS)->maxSize(2048)->image()->storeFiles(false)->required();
        $uploaded = fn (array $data): array => array_values(array_filter((array) ($data['photos'] ?? []), fn ($file): bool => $file instanceof UploadedFile));
        $service = fn (): InventoryLoanService => app(InventoryLoanService::class);
        $done = fn (string $title) => Notification::make()->title($title)->success()->send();

        return [
            Action::make('approve')->label('Setujui')->icon(Heroicon::OutlinedCheck)->color('success')
                ->visible(fn (InventoryLoan $record): bool => $service()->canDecide($record, auth()->user()))
                ->schema([$note('Catatan (opsional)', false)])
                ->action(function (InventoryLoan $record, array $data) use ($service, $done): void {
                    $service()->approve($record, auth()->user(), $data['note'] ?? null);
                    $done('Peminjaman disetujui');
                }),
            Action::make('reject')->label('Tolak')->icon(Heroicon::OutlinedXMark)->color('danger')
                ->visible(fn (InventoryLoan $record): bool => $service()->canDecide($record, auth()->user()))
                ->schema([$note('Alasan penolakan')])
                ->action(function (InventoryLoan $record, array $data) use ($service, $done): void {
                    $service()->reject($record, auth()->user(), $data['note']);
                    $done('Peminjaman ditolak');
                }),
            Action::make('handOver')->label('Serahkan barang')->icon(Heroicon::OutlinedHandRaised)->color('primary')
                ->visible(fn (InventoryLoan $record): bool => $service()->canHandOver($record, auth()->user()))
                ->schema([$note('Kondisi awal dan kelengkapan barang'), $photos('Foto barang saat diserahkan')])
                ->action(function (InventoryLoan $record, array $data) use ($service, $done, $uploaded): void {
                    $service()->handOver($record, auth()->user(), $data['note'], $uploaded($data));
                    $done('Barang diserahkan, menunggu konfirmasi peminjam');
                }),
            Action::make('confirmReceipt')->label('Saya sudah menerima barang')->icon(Heroicon::OutlinedCheckBadge)->color('success')
                ->visible(fn (InventoryLoan $record): bool => $service()->canConfirmReceipt($record, auth()->user()))
                ->schema([Checkbox::make('confirm')->label('Barang dan kelengkapannya sudah saya terima dalam kondisi sesuai catatan penyerahan.')->accepted()])
                ->action(function (InventoryLoan $record) use ($service, $done): void {
                    $service()->confirmReceipt($record, auth()->user());
                    $done('Penerimaan dikonfirmasi');
                }),
            Action::make('physicalReceipt')->label('Catat tanda terima fisik')->icon(Heroicon::OutlinedDocumentCheck)->color('gray')
                ->visible(fn (InventoryLoan $record): bool => $record->status === LoanStatus::AwaitingReceipt && auth()->user()->employee?->id === $record->handover_employee_id)
                ->modalDescription('Untuk peminjam yang tidak bisa konfirmasi di aplikasi. Unggah foto tanda terima yang sudah ditandatangani.')
                ->schema([$note('Keterangan tanda terima'), $photos('Foto tanda terima bertanda tangan')])
                ->action(function (InventoryLoan $record, array $data) use ($service, $done, $uploaded): void {
                    $service()->recordPhysicalReceipt($record, auth()->user(), $data['note'], $uploaded($data));
                    $done('Tanda terima fisik dicatat');
                }),
            Action::make('receiveReturn')->label('Terima pengembalian')->icon(Heroicon::OutlinedArrowUturnLeft)->color('success')
                ->visible(fn (InventoryLoan $record): bool => $service()->canReceiveReturn($record, auth()->user()))
                ->schema([
                    Select::make('condition')->label('Kondisi saat kembali')->options(InventoryCondition::class)->default(InventoryCondition::Good)->required(),
                    $note('Hasil pemeriksaan'),
                    $photos('Foto barang saat kembali'),
                ])
                ->action(function (InventoryLoan $record, array $data) use ($service, $done, $uploaded): void {
                    $condition = $data['condition'] instanceof InventoryCondition ? $data['condition'] : InventoryCondition::from($data['condition']);
                    $service()->receiveReturn($record, auth()->user(), $condition, $data['note'], $uploaded($data));
                    $done('Pengembalian dicatat');
                }),
            Action::make('cancel')->label('Batalkan')->icon(Heroicon::OutlinedNoSymbol)->color('gray')
                ->visible(fn (InventoryLoan $record): bool => $service()->canCancel($record, auth()->user()))
                ->schema([$note('Alasan pembatalan')])
                ->action(function (InventoryLoan $record, array $data) use ($service, $done): void {
                    $service()->cancel($record, auth()->user(), $data['note']);
                    $done('Peminjaman dibatalkan');
                }),
        ];
    }

    /**
     * @return array<int, string>
     */
    private static function lendableItemOptions(): array
    {
        /** @var User $user */
        $user = auth()->user();

        return InventoryItem::query()
            ->active()
            ->when(! $user->isHrd(), fn (Builder $query) => $query->where('department_id', $user->employee?->department_id ?? 0))
            ->orderBy('name')
            ->get()
            ->filter(fn (InventoryItem $item): bool => $item->isLendable())
            ->mapWithKeys(fn (InventoryItem $item): array => [$item->id => "{$item->name} ({$item->code})"])
            ->all();
    }

    /**
     * @param  Builder<Employee>  $query
     * @return array<int, string>
     */
    private static function employeeOptions(Builder $query): array
    {
        return $query->where('is_active', true)->orderBy('name')->get()
            ->mapWithKeys(fn (Employee $employee): array => [$employee->id => "{$employee->name} ({$employee->nik})"])
            ->all();
    }

    public static function getPages(): array
    {
        return [
            'index' => ListInventoryLoans::route('/'),
            'view' => ViewInventoryLoan::route('/{record}'),
        ];
    }
}
