<?php

namespace App\Filament\Resources\RepairTickets;

use App\Enums\RepairAssetCondition;
use App\Enums\RepairAssetType;
use App\Enums\RepairMethod;
use App\Enums\RepairPriority;
use App\Enums\RepairTicketStatus;
use App\Filament\Resources\PurchaseRequests\PurchaseRequestResource;
use App\Filament\Resources\RepairTickets\Pages\ListRepairTickets;
use App\Filament\Resources\RepairTickets\Pages\ViewRepairTicket;
use App\Models\Attachment;
use App\Models\Employee;
use App\Models\RepairTicket;
use App\Models\User;
use App\Policies\RepairTicketPolicy;
use App\Services\RepairTicketService;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Radio;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Infolists\Components\RepeatableEntry;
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

class RepairTicketResource extends Resource
{
    protected static ?string $model = RepairTicket::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedWrenchScrewdriver;

    protected static string|UnitEnum|null $navigationGroup = 'Aset & Umum';

    protected static ?string $modelLabel = 'tiket perbaikan';

    protected static ?string $pluralModelLabel = 'e-Tiket Perbaikan';

    protected static ?string $slug = 'tiket-perbaikan';

    protected static ?string $recordTitleAttribute = 'code';

    protected static ?int $navigationSort = 30;

    /**
     * @return Builder<RepairTicket>
     */
    public static function getEloquentQuery(): Builder
    {
        /** @var User|null $user */
        $user = auth()->user();
        $query = parent::getEloquentQuery()->with(['requester', 'department', 'pic']);

        if ($user !== null && RepairTicketPolicy::seesAll($user)) {
            return $query;
        }

        $employee = $user?->employee;

        return $query->where(fn (Builder $query) => $query
            ->where('requester_employee_id', $employee?->id ?? 0)
            ->orWhere('pic_employee_id', $employee?->id ?? 0)
            ->when($user !== null && RepairTicketPolicy::seesDepartment($user), fn (Builder $query) => $query->orWhere('department_id', $employee?->department_id ?? 0)));
    }

    public static function getNavigationBadge(): ?string
    {
        /** @var User|null $user */
        $user = auth()->user();
        $employeeId = $user?->employee?->id;

        if ($user === null || $employeeId === null) {
            return null;
        }

        $count = RepairTicket::query()->where(fn (Builder $query) => $query
            ->when(RepairTicketService::isTechnician($user), fn (Builder $query) => $query->orWhere('status', RepairTicketStatus::New))
            ->orWhere(fn (Builder $query) => $query->whereIn('status', [RepairTicketStatus::InProgress, RepairTicketStatus::AtVendor, RepairTicketStatus::AwaitingProcurement])->where('pic_employee_id', $employeeId))
            ->orWhere(fn (Builder $query) => $query->where('status', RepairTicketStatus::AwaitingVerification)->where('requester_employee_id', $employeeId)))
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
            Section::make('Laporan kerusakan')->columns(3)->columnSpanFull()->schema([
                TextEntry::make('asset_name')->label('Aset')
                    ->helperText(fn (RepairTicket $record): string => $record->asset_type->getLabel().' · '.$record->asset_code),
                TextEntry::make('location')->label('Lokasi'),
                TextEntry::make('status')->label('Status')->badge(),
                TextEntry::make('requester.name')->label('Pemohon')
                    ->helperText(fn (RepairTicket $record): string => ($record->department?->name ?? '-').' · kontak '.$record->contact),
                TextEntry::make('priority')->label('Prioritas')->badge(),
                TextEntry::make('asset_condition')->label('Kondisi aset')
                    ->helperText(fn (RepairTicket $record): string => 'Kejadian '.$record->incident_date->translatedFormat('j M Y')),
                TextEntry::make('description')->label('Kerusakan dan kronologi')->columnSpanFull(),
                TextEntry::make('impact')->label('Dampak pada pekerjaan')->columnSpanFull(),
            ]),
            Section::make('Penanganan Maintenance')->columns(3)->columnSpanFull()
                ->visible(fn (RepairTicket $record): bool => $record->method !== null)
                ->schema([
                    TextEntry::make('method')->label('Keputusan'),
                    TextEntry::make('pic.name')->label('PIC'),
                    TextEntry::make('target_date')->label('Target selesai')->date('j M Y')
                        ->color(fn (RepairTicket $record): ?string => $record->isOverdue() ? 'danger' : null)
                        ->helperText(fn (RepairTicket $record): ?string => $record->isOverdue() ? 'Melewati target' : null),
                    TextEntry::make('diagnosis')->label('Diagnosis')->columnSpanFull(),
                    TextEntry::make('plan')->label('Rencana')->columnSpanFull(),
                    TextEntry::make('estimated_cost')->label('Estimasi biaya')->formatStateUsing(fn (?int $state): string => RepairTicketService::rupiah($state)),
                    TextEntry::make('vendor')->label('Vendor')
                        ->visible(fn (RepairTicket $record): bool => $record->method === RepairMethod::Vendor)
                        ->helperText(fn (RepairTicket $record): ?string => $record->vendor ? $record->vendor_contact.' · serah terima '.$record->vendor_handover : null),
                    TextEntry::make('procurement_note')->label('Pengadaan')
                        ->visible(fn (RepairTicket $record): bool => $record->method === RepairMethod::Procurement)
                        ->state(fn (RepairTicket $record): string => ($purchase = $record->activePurchase())
                            ? "{$purchase->code} · {$purchase->status->getLabel()}"
                            : 'Belum ada purchase. Ajukan lewat menu Purchase dan pilih tiket ini.')
                        ->url(fn (RepairTicket $record): ?string => ($purchase = $record->activePurchase()) && PurchaseRequestResource::canView($purchase) ? PurchaseRequestResource::getUrl('view', ['record' => $purchase]) : null),
                ]),
            Section::make('Hasil pekerjaan')->columns(3)->columnSpanFull()
                ->visible(fn (RepairTicket $record): bool => $record->work_done !== null)
                ->schema([
                    TextEntry::make('work_done')->label('Pekerjaan yang dilakukan')->columnSpan(2),
                    TextEntry::make('actual_cost')->label('Biaya aktual')->formatStateUsing(fn (?int $state): string => RepairTicketService::rupiah($state)),
                    TextEntry::make('test_result')->label('Hasil uji fungsi')->columnSpanFull(),
                ]),
            Section::make('Foto')->columnSpanFull()->schema([
                TextEntry::make('attachments')->hiddenLabel()
                    ->state(fn (RepairTicket $record): array => $record->attachments
                        ->map(fn (Attachment $attachment): string => '<a class="underline" target="_blank" href="'.e(route('attachments.show', $attachment)).'">'.e($attachment->original_name).'</a>')
                        ->all())
                    ->html()
                    ->listWithLineBreaks()
                    ->placeholder('Belum ada foto'),
            ]),
            Section::make('Riwayat tiket')->columnSpanFull()->schema([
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
            ->emptyStateHeading('Belum ada tiket perbaikan')
            ->emptyStateDescription('Kepala atau Manager bisa melaporkan alat, mesin, kendaraan, atau fasilitas yang rusak.')
            ->emptyStateIcon(Heroicon::OutlinedWrenchScrewdriver)
            ->columns([
                TextColumn::make('code')->label('No.')->searchable()
                    ->description(fn (RepairTicket $record): string => $record->created_at->translatedFormat('j M Y')),
                TextColumn::make('asset_name')->label('Aset')->weight('medium')->searchable(['asset_name', 'asset_code', 'location'])->wrap()
                    ->description(fn (RepairTicket $record): string => $record->asset_code.' · '.$record->location),
                TextColumn::make('requester.name')->label('Pemohon')->searchable()
                    ->description(fn (RepairTicket $record): ?string => $record->department?->name),
                TextColumn::make('priority')->label('Prioritas')->badge(),
                TextColumn::make('status')->label('Status')->badge()
                    ->description(fn (RepairTicket $record): string => $record->pic?->name ?? 'Belum ditugaskan'),
                TextColumn::make('target_date')->label('Target')->date('j M Y')->sortable()->placeholder('-')
                    ->color(fn (RepairTicket $record): ?string => $record->isOverdue() ? 'danger' : null),
            ])
            ->filters([
                SelectFilter::make('status')->label('Status')->options(RepairTicketStatus::class),
                SelectFilter::make('priority')->label('Prioritas')->options(RepairPriority::class),
            ])
            ->recordUrl(fn (RepairTicket $record): string => self::getUrl('view', ['record' => $record]));
    }

    public static function submitAction(): Action
    {
        return Action::make('create')
            ->label('Laporkan kerusakan')
            ->icon(Heroicon::OutlinedWrenchScrewdriver)
            ->modalHeading('Permintaan perbaikan')
            ->modalDescription('Nama pemohon, departemen, nomor tiket, dan waktu pengajuan dicatat otomatis.')
            ->modalWidth('3xl')
            ->schema(self::reportFields('Foto kerusakan (opsional)'))
            ->action(function (array $data, RepairTicketService $service, Action $action): void {
                $ticket = $service->submit($data, self::uploaded($data), auth()->user());
                Notification::make()->title("Tiket {$ticket->code} terkirim ke Maintenance")->success()->send();
                $action->redirect(self::getUrl('view', ['record' => $ticket]));
            });
    }

    /**
     * @return array<int, Action>
     */
    public static function workflowActions(): array
    {
        $note = fn (string $label): Textarea => Textarea::make('note')->label($label)->required()->minLength(5)->maxLength(2000);
        $service = fn (): RepairTicketService => app(RepairTicketService::class);
        $done = fn (string $title) => Notification::make()->title($title)->success()->send();

        return [
            Action::make('assess')
                ->label(fn (RepairTicket $record): string => $record->method === null ? 'Periksa & tentukan penanganan' : 'Ubah penanganan/PIC')
                ->icon(Heroicon::OutlinedClipboardDocumentCheck)
                ->color(fn (RepairTicket $record): string => $record->method === null ? 'primary' : 'gray')
                ->visible(fn (RepairTicket $record): bool => $service()->canAssess($record, auth()->user()))
                ->modalWidth('3xl')
                ->fillForm(fn (RepairTicket $record): array => [
                    'method' => $record->method, 'diagnosis' => $record->diagnosis, 'plan' => $record->plan,
                    'pic_employee_id' => $record->pic_employee_id ?? auth()->user()->employee?->id,
                    'target_date' => $record->target_date ?? today()->addDays(3), 'estimated_cost' => $record->estimated_cost ?? 0,
                    'vendor' => $record->vendor, 'vendor_contact' => $record->vendor_contact, 'vendor_handover' => $record->vendor_handover,
                ])
                ->schema([
                    Radio::make('method')->label('Keputusan Maintenance')->options(RepairMethod::class)->required()->live()->inline(),
                    Textarea::make('diagnosis')->label('Diagnosis')->required()->minLength(10)->maxLength(2000),
                    Textarea::make('plan')->label('Rencana penanganan')->required()->minLength(10)->maxLength(2000),
                    Grid::make(3)->schema([
                        Select::make('pic_employee_id')->label('PIC teknisi')->required()
                            ->options(fn (RepairTicket $record): array => RepairTicketService::technicians()
                                ->whereKeyNot($record->requester_employee_id)->orderBy('name')->get()
                                ->mapWithKeys(fn (Employee $employee): array => [$employee->id => "{$employee->name} ({$employee->nik})"])->all()),
                        DatePicker::make('target_date')->label('Target selesai')->minDate(today())->required(),
                        TextInput::make('estimated_cost')->label('Estimasi biaya')->prefix('Rp')->integer()->minValue(0)->default(0),
                    ]),
                    Grid::make(3)->visible(fn (Get $get): bool => self::methodOf($get('method')) === RepairMethod::Vendor)->schema([
                        TextInput::make('vendor')->label('Nama vendor/bengkel')->required()->maxLength(255),
                        TextInput::make('vendor_contact')->label('Kontak vendor')->required()->maxLength(255),
                        TextInput::make('vendor_handover')->label('No./rencana serah terima')->required()->maxLength(255),
                    ]),
                ])
                ->action(function (RepairTicket $record, array $data) use ($service, $done): void {
                    $service()->assess($record, auth()->user(), $data);
                    $done('Penanganan disimpan');
                }),
            Action::make('progress')->label('Catat perkembangan')->icon(Heroicon::OutlinedChatBubbleLeftEllipsis)->color('gray')
                ->visible(fn (RepairTicket $record): bool => $service()->canWork($record, auth()->user()))
                ->schema([$note('Perkembangan pekerjaan')])
                ->action(function (RepairTicket $record, array $data) use ($service, $done): void {
                    $service()->addProgress($record, auth()->user(), $data['note']);
                    $done('Perkembangan dicatat');
                }),
            Action::make('complete')->label('Selesaikan pekerjaan')->icon(Heroicon::OutlinedCheckCircle)->color('success')
                ->visible(fn (RepairTicket $record): bool => $service()->canWork($record, auth()->user()))
                ->modalDescription('Pemohon akan diminta memverifikasi hasilnya.')
                ->schema([
                    Textarea::make('work_done')->label('Pekerjaan yang dilakukan')->required()->minLength(10)->maxLength(2000),
                    Textarea::make('test_result')->label('Hasil uji fungsi')->required()->minLength(10)->maxLength(2000),
                    TextInput::make('actual_cost')->label('Biaya aktual')->prefix('Rp')->integer()->minValue(0)->default(0),
                    self::photosField('Foto hasil pekerjaan (opsional)'),
                ])
                ->action(function (RepairTicket $record, array $data) use ($service, $done): void {
                    $service()->complete($record, auth()->user(), $data, self::uploaded($data));
                    $done('Pekerjaan selesai, menunggu verifikasi pemohon');
                }),
            Action::make('verify')->label('Verifikasi hasil')->icon(Heroicon::OutlinedCheckBadge)->color('success')
                ->visible(fn (RepairTicket $record): bool => $service()->canVerify($record, auth()->user()))
                ->schema([
                    Radio::make('result')->label('Hasil pemeriksaan Anda')->required()->options([
                        'accept' => 'Terima, aset sudah berfungsi',
                        'return' => 'Kembalikan ke Maintenance',
                    ]),
                    $note('Catatan'),
                ])
                ->action(function (RepairTicket $record, array $data) use ($service, $done): void {
                    $accepted = $data['result'] === 'accept';
                    $service()->verify($record, auth()->user(), $accepted, $data['note']);
                    $done($accepted ? 'Tiket selesai' : 'Tiket dikembalikan ke Maintenance');
                }),
            Action::make('edit')->label('Ubah laporan')->icon(Heroicon::OutlinedPencilSquare)->color('gray')
                ->visible(fn (RepairTicket $record): bool => $service()->canEdit($record, auth()->user()))
                ->modalWidth('3xl')
                ->fillForm(fn (RepairTicket $record): array => [
                    ...$record->only(['requester_employee_id', 'asset_type', 'asset_name', 'asset_code', 'location', 'incident_date', 'priority', 'asset_condition', 'description', 'impact', 'contact']),
                ])
                ->schema(fn (): array => self::reportFields('Tambah foto (opsional)'))
                ->action(function (RepairTicket $record, array $data) use ($service, $done): void {
                    $service()->update($record, $data, self::uploaded($data), auth()->user());
                    $done('Laporan diperbarui');
                }),
            Action::make('cancel')->label('Batalkan tiket')->icon(Heroicon::OutlinedNoSymbol)->color('gray')
                ->visible(fn (RepairTicket $record): bool => $service()->canCancel($record, auth()->user()))
                ->schema([$note('Alasan pembatalan')])
                ->action(function (RepairTicket $record, array $data) use ($service, $done): void {
                    $service()->cancel($record, auth()->user(), $data['note']);
                    $done('Tiket dibatalkan');
                }),
        ];
    }

    /**
     * @return array<int, mixed>
     */
    private static function reportFields(string $photoLabel): array
    {
        return [
            Select::make('requester_employee_id')->label('Pemohon / pemilik area yang memeriksa hasil')
                ->helperText('Untuk teknisi atau HRD yang mencatat laporan atas nama orang lain. Kosongkan bila Anda sendiri pemohonnya.')
                ->visible(fn (): bool => RepairTicketService::canSubmitForOthers(auth()->user()))
                ->options(fn (): array => RepairTicketService::requesterOptions()->orderBy('name')->pluck('name', 'id')->all())
                ->default(fn (): ?int => RepairTicketService::isTechnician(auth()->user()) ? auth()->user()->employee?->supervisor_id : null)
                ->searchable(),
            Grid::make(3)->schema([
                Select::make('asset_type')->label('Jenis aset')->options(RepairAssetType::class)->required(),
                TextInput::make('asset_name')->label('Nama alat/mesin/kendaraan')->required()->minLength(3)->maxLength(255),
                TextInput::make('asset_code')->label('Kode aset/nomor seri/nomor polisi')->required()->minLength(2)->maxLength(100),
                TextInput::make('location')->label('Lokasi aset')->required()->minLength(3)->maxLength(255),
                DatePicker::make('incident_date')->label('Tanggal kejadian')->default(today())->maxDate(today())->required(),
                TextInput::make('contact')->label('Kontak yang bisa dihubungi')->required()->minLength(3)->maxLength(100)
                    ->default(fn (): ?string => auth()->user()->employee?->phone),
                Select::make('priority')->label('Prioritas')->options(RepairPriority::class)->default(RepairPriority::Normal)->required(),
                Select::make('asset_condition')->label('Kondisi aset')->options(RepairAssetCondition::class)->required()->columnSpan(2),
            ]),
            Textarea::make('description')->label('Keluhan, gejala, dan kronologi kerusakan')->required()->minLength(10)->maxLength(2000),
            Textarea::make('impact')->label('Dampak pada pekerjaan dan tindakan awal')->required()->minLength(5)->maxLength(2000),
            self::photosField($photoLabel),
        ];
    }

    private static function photosField(string $label): FileUpload
    {
        return FileUpload::make('photos')->label($label)
            ->multiple()->maxFiles(RepairTicketService::MAX_PHOTOS)->maxSize(2048)->image()->storeFiles(false)
            ->helperText('Maksimal '.RepairTicketService::MAX_PHOTOS.' foto, masing-masing 2 MB.');
    }

    /**
     * @param  array<string, mixed>  $data
     * @return list<UploadedFile>
     */
    private static function uploaded(array $data): array
    {
        return array_values(array_filter((array) ($data['photos'] ?? []), fn ($file): bool => $file instanceof UploadedFile));
    }

    private static function methodOf(RepairMethod|string|null $method): ?RepairMethod
    {
        return $method instanceof RepairMethod ? $method : RepairMethod::tryFrom((string) $method);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListRepairTickets::route('/'),
            'view' => ViewRepairTicket::route('/{record}'),
        ];
    }
}
