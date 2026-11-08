<?php

namespace App\Filament\Resources\EmploymentContracts;

use App\Enums\ContractStatus;
use App\Enums\ContractType;
use App\Filament\Resources\EmploymentContracts\Pages\ListEmploymentContracts;
use App\Filament\Resources\EmploymentContracts\Pages\ViewEmploymentContract;
use App\Models\Employee;
use App\Models\EmploymentContract;
use App\Models\User;
use App\Services\EmploymentContractService;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\Checkbox;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\ViewField;
use Filament\Infolists\Components\ImageEntry;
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
use UnitEnum;

/**
 * Kontrak kerja digital (PKWT/PKWTT): dibuat HRD, ditandatangani Direksi lalu karyawan dari HP atau web.
 */
class EmploymentContractResource extends Resource
{
    protected static ?string $model = EmploymentContract::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedDocumentCheck;

    protected static string|UnitEnum|null $navigationGroup = 'Karyawan';

    protected static ?string $modelLabel = 'kontrak kerja';

    protected static ?string $pluralModelLabel = 'Kontrak Kerja';

    protected static ?string $slug = 'kontrak-kerja';

    protected static ?int $navigationSort = 16;

    public static function getEloquentQuery(): Builder
    {
        /** @var User|null $user */
        $user = auth()->user();
        $query = parent::getEloquentQuery()->with('employee');

        if ($user?->isHrd() || $user?->hasRole(User::ROLE_DIRECTOR)) {
            return $query;
        }

        return $query->where('employee_id', $user?->employee?->id ?? 0)
            ->whereIn('status', [ContractStatus::AwaitingEmployee, ContractStatus::Signed]);
    }

    public static function getNavigationBadge(): ?string
    {
        /** @var User|null $user */
        $user = auth()->user();

        if ($user === null) {
            return null;
        }

        $waiting = match (true) {
            $user->hasRole(User::ROLE_DIRECTOR) => EmploymentContract::query()->where('status', ContractStatus::AwaitingCompany)->where('employee_id', '!=', $user->employee?->id ?? 0)->count(),
            default => EmploymentContract::query()->where('status', ContractStatus::AwaitingEmployee)->where('employee_id', $user->employee?->id ?? 0)->count(),
        };

        return $waiting > 0 ? (string) $waiting : null;
    }

    /**
     * Isian syarat kontrak yang diisi HRD (tanpa upah; upah diisi Direksi).
     *
     * @return array<int, mixed>
     */
    public static function termFields(bool $withEmployee): array
    {
        return [
            Grid::make(2)->schema([
                Select::make('employee_id')->label('Karyawan')->required()->searchable()->visible($withEmployee)->columnSpanFull()
                    ->options(fn (): array => Employee::query()->where('is_active', true)->orderBy('name')->get()
                        ->mapWithKeys(fn (Employee $employee): array => [$employee->id => "{$employee->name} ({$employee->nik})"])->all()),
                Select::make('type')->label('Jenis kontrak')->options(ContractType::class)->required()->live()
                    ->default(ContractType::Fixed->value),
                DatePicker::make('start_date')->label('Mulai berlaku')->required()->default(today()),
                DatePicker::make('end_date')->label('Berakhir')
                    ->visible(fn (Get $get): bool => self::typeFrom($get('type')) === ContractType::Fixed)
                    ->required(fn (Get $get): bool => self::typeFrom($get('type')) === ContractType::Fixed)
                    ->helperText('PKWT tidak boleh ada masa percobaan.'),
                TextInput::make('probation_months')->label('Masa percobaan')->numeric()->integer()->minValue(0)
                    ->maxValue(EmploymentContractService::MAX_PROBATION_MONTHS)->default(0)->suffix('bulan')
                    ->visible(fn (Get $get): bool => self::typeFrom($get('type')) === ContractType::Permanent),
                TextInput::make('work_location')->label('Lokasi kerja')->maxLength(255)->placeholder('Kosongkan = cabang karyawan'),
            ]),
            Textarea::make('extra_terms')->label('Ketentuan tambahan (opsional)')->rows(3)->maxLength(3000)
                ->helperText('Masuk ke Pasal Ketentuan Tambahan. Contoh: fasilitas mes, target kerja, penempatan.'),
        ];
    }

    public static function infolist(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('Kontrak')->columns(3)->columnSpanFull()->schema([
                TextEntry::make('employee.name')->label('Karyawan')->helperText(fn (EmploymentContract $record): string => $record->employee->nik),
                TextEntry::make('type')->label('Jenis')->badge(),
                TextEntry::make('status')->label('Status')->badge()
                    ->helperText(fn (EmploymentContract $record): ?string => $record->cancel_reason),
                TextEntry::make('start_date')->label('Masa berlaku')
                    ->state(fn (EmploymentContract $record): string => $record->start_date->translatedFormat('j M Y').' – '.($record->end_date?->translatedFormat('j M Y') ?? 'tidak ditentukan')),
                TextEntry::make('position_name')->label('Jabatan')->placeholder('-')->helperText(fn (EmploymentContract $record): ?string => $record->department_name),
                TextEntry::make('wage')->label('Upah')
                    ->state(fn (EmploymentContract $record): string => $record->wageText(auth()->user())),
            ]),
            Section::make('Isi kontrak')->columnSpanFull()
                ->description(fn (EmploymentContract $record): ?string => $record->body === null ? 'Pratinjau dari template. Isi dikunci saat Direksi menandatangani.' : null)
                ->schema([
                    TextEntry::make('body')->hiddenLabel()
                        ->state(fn (EmploymentContract $record): string => $record->body !== null
                            ? $record->bodyFor(auth()->user())
                            : str_replace(EmploymentContract::WAGE_PLACEHOLDER, $record->wageText(auth()->user()), app(EmploymentContractService::class)->render($record)))
                        ->extraAttributes(['style' => 'white-space: pre-line; line-height: 1.65;']),
                ]),
            Section::make('Tanda tangan elektronik')->columns(2)->columnSpanFull()
                ->visible(fn (EmploymentContract $record): bool => $record->company_signed_at !== null)
                ->schema([
                    ImageEntry::make('company_signature')->label('Pihak perusahaan')->imageHeight(80)
                        ->state(fn (EmploymentContract $record): ?string => $record->signatureDataUri('company'))
                        ->helperText(fn (EmploymentContract $record): string => "{$record->company_signer_name} ({$record->company_signer_title}) · ".$record->company_signed_at->timezone('Asia/Jakarta')->translatedFormat('j M Y H:i').' WIB'),
                    ImageEntry::make('employee_signature')->label('Karyawan')->imageHeight(80)
                        ->state(fn (EmploymentContract $record): ?string => $record->signatureDataUri('employee'))
                        ->placeholder('Belum ditandatangani')
                        ->helperText(fn (EmploymentContract $record): ?string => $record->employee_signed_at
                            ? $record->employee->name.' · '.$record->employee_signed_at->timezone('Asia/Jakarta')->translatedFormat('j M Y H:i').' WIB · '.($record->employee_signed_device ?? 'web')
                            : null),
                    TextEntry::make('body_hash')->label('Sidik isi kontrak')->columnSpanFull()->fontFamily('mono')->size('xs')
                        ->helperText('Kode ini berubah bila isi kontrak diubah setelah ditandatangani.'),
                ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('id', 'desc')
            ->emptyStateHeading('Belum ada kontrak kerja')
            ->emptyStateDescription('HRD membuat kontrak dari template, Direksi menandatangani, lalu karyawan menandatangani dari HP.')
            ->emptyStateIcon(Heroicon::OutlinedDocumentCheck)
            ->columns([
                TextColumn::make('code')->label('Nomor')->searchable()->weight('medium')
                    ->description(fn (EmploymentContract $record): string => $record->type->getLabel()),
                TextColumn::make('employee.name')->label('Karyawan')->searchable()
                    ->description(fn (EmploymentContract $record): ?string => $record->position_name),
                TextColumn::make('start_date')->label('Masa berlaku')
                    ->formatStateUsing(fn (EmploymentContract $record): string => $record->start_date->translatedFormat('j M Y').' – '.($record->end_date?->translatedFormat('j M Y') ?? 'tetap')),
                TextColumn::make('status')->label('Status')->badge(),
            ])
            ->filters([
                SelectFilter::make('status')->label('Status')->options(ContractStatus::class),
                SelectFilter::make('type')->label('Jenis')->options(ContractType::class),
            ])
            ->recordUrl(fn (EmploymentContract $record): string => self::getUrl('view', ['record' => $record]));
    }

    public static function createAction(): Action
    {
        return Action::make('create')->label('Buat kontrak')->icon(Heroicon::OutlinedPlus)
            ->visible(fn (): bool => EmploymentContractService::canManage(auth()->user()))
            ->modalWidth('2xl')
            ->modalDescription('Isi kontrak diambil dari template. Upah diisi Direksi saat menandatangani, jadi tidak perlu diisi di sini.')
            ->schema(self::termFields(true))
            ->action(function (array $data, EmploymentContractService $service, Action $action): void {
                $contract = $service->create($data, auth()->user());
                Notification::make()->title("Kontrak {$contract->code} dibuat sebagai draft")->success()->send();
                $action->redirect(self::getUrl('view', ['record' => $contract]));
            });
    }

    /**
     * @return array<int, Action>
     */
    public static function workflowActions(): array
    {
        $service = fn (): EmploymentContractService => app(EmploymentContractService::class);
        $isDraftForHrd = fn (EmploymentContract $record): bool => $record->status === ContractStatus::Draft && EmploymentContractService::canManage(auth()->user());

        return [
            Action::make('signAsEmployee')->label('Tanda tangani')->icon(Heroicon::OutlinedPencil)->color('primary')
                ->visible(fn (EmploymentContract $record): bool => EmploymentContractService::canSignAsEmployee(auth()->user(), $record))
                ->modalHeading('Tanda tangani kontrak kerja')
                ->modalDescription('Pastikan Anda sudah membaca seluruh isi kontrak di halaman ini. Waktu, alamat IP, dan perangkat Anda dicatat sebagai bukti tanda tangan.')
                ->schema([
                    ViewField::make('signature')->label('Tanda tangan Anda')->view('filament.forms.signature-pad')->required()
                        ->validationMessages(['required' => 'Tanda tangani dulu di kotak yang tersedia.']),
                    Checkbox::make('agreed')->label('Saya sudah membaca, memahami, dan menyetujui seluruh isi kontrak ini.')->accepted()
                        ->validationMessages(['accepted' => 'Centang pernyataan ini untuk menandatangani.']),
                ])
                ->action(function (EmploymentContract $record, array $data) use ($service): void {
                    $service()->signAsEmployee($record, auth()->user(), (bool) $data['agreed'], (string) $data['signature'], request()->ip(), 'Web · '.mb_substr((string) request()->userAgent(), 0, 180));
                    Notification::make()->title('Kontrak ditandatangani. Terima kasih!')->success()->send();
                }),
            Action::make('signAsCompany')->label('Tanda tangani sebagai Direksi')->icon(Heroicon::OutlinedPencil)->color('primary')
                ->visible(fn (EmploymentContract $record): bool => EmploymentContractService::canSignForCompany(auth()->user(), $record))
                ->modalDescription('Upah hanya terlihat oleh Direksi dan karyawan yang bersangkutan. Setelah ditandatangani, isi kontrak dikunci dan dikirim ke karyawan.')
                ->fillForm(function (EmploymentContract $record) use ($service): array {
                    $wage = $service()->suggestedWage($record);

                    return [
                        'wage_amount' => $wage['amount'],
                        'wage_period' => $wage['period'],
                        'signer_title' => auth()->user()->employee?->position?->name ?? 'Direksi',
                    ];
                })
                ->schema([
                    Grid::make(2)->schema([
                        TextInput::make('wage_amount')->label('Upah')->numeric()->integer()->minValue(1)->prefix('Rp')->required()
                            ->helperText('Diisi otomatis dari Data Gaji bila sudah ada.'),
                        Select::make('wage_period')->label('Per')->options(['bulan' => 'Bulan', 'hari' => 'Hari kerja (Harian Lepas)'])->required(),
                        TextInput::make('signer_title')->label('Jabatan penanda tangan')->required()->maxLength(120)->columnSpanFull(),
                    ]),
                    ViewField::make('signature')->label('Tanda tangan')->view('filament.forms.signature-pad')->required()
                        ->validationMessages(['required' => 'Tanda tangani dulu di kotak yang tersedia.']),
                ])
                ->action(function (EmploymentContract $record, array $data) use ($service): void {
                    $service()->signAsCompany($record, auth()->user(), (int) $data['wage_amount'], (string) $data['wage_period'], (string) $data['signature'], request()->ip(), (string) $data['signer_title']);
                    Notification::make()->title('Kontrak ditandatangani dan dikirim ke karyawan')->success()->send();
                }),
            Action::make('submit')->label('Kirim ke Direksi')->icon(Heroicon::OutlinedPaperAirplane)->color('primary')
                ->visible($isDraftForHrd)
                ->requiresConfirmation()
                ->modalDescription('Direksi akan mengisi upah dan menandatangani. Setelah dikirim, kontrak tidak bisa diubah lagi.')
                ->action(function (EmploymentContract $record) use ($service): void {
                    $service()->submit($record, auth()->user());
                    Notification::make()->title('Kontrak dikirim ke Direksi')->success()->send();
                }),
            Action::make('edit')->label('Ubah')->icon(Heroicon::OutlinedPencilSquare)->color('gray')
                ->visible($isDraftForHrd)
                ->modalWidth('2xl')
                ->fillForm(fn (EmploymentContract $record): array => [
                    'type' => $record->type->value,
                    'start_date' => $record->start_date->toDateString(),
                    'end_date' => $record->end_date?->toDateString(),
                    'probation_months' => $record->probation_months,
                    'work_location' => $record->work_location,
                    'extra_terms' => $record->extra_terms,
                ])
                ->schema(self::termFields(false))
                ->action(function (EmploymentContract $record, array $data) use ($service): void {
                    $service()->update($record, $data, auth()->user());
                    Notification::make()->title('Kontrak diperbarui')->success()->send();
                }),
            Action::make('print')->label('Cetak / PDF')->icon(Heroicon::OutlinedPrinter)->color('gray')
                ->url(fn (EmploymentContract $record): string => route('contracts.print', $record), shouldOpenInNewTab: true),
            Action::make('cancel')->label('Batalkan')->icon(Heroicon::OutlinedXMark)->color('danger')
                ->visible(fn (EmploymentContract $record): bool => EmploymentContractService::canManage(auth()->user()) && ! in_array($record->status, [ContractStatus::Signed, ContractStatus::Cancelled], true))
                ->schema([Textarea::make('reason')->label('Alasan pembatalan')->required()->minLength(5)->maxLength(255)])
                ->action(function (EmploymentContract $record, array $data) use ($service): void {
                    $service()->cancel($record, auth()->user(), $data['reason']);
                    Notification::make()->title('Kontrak dibatalkan')->success()->send();
                }),
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => ListEmploymentContracts::route('/'),
            'view' => ViewEmploymentContract::route('/{record}'),
        ];
    }

    private static function typeFrom(mixed $state): ?ContractType
    {
        return $state instanceof ContractType ? $state : ContractType::tryFrom((string) $state);
    }
}
