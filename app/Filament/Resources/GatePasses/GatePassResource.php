<?php

namespace App\Filament\Resources\GatePasses;

use App\Enums\GatePassKind;
use App\Enums\GateVehicleType;
use App\Filament\Resources\GatePasses\Pages\ManageGatePasses;
use App\Filament\Resources\GatePasses\Pages\ViewGatePass;
use App\Models\Attachment;
use App\Models\Employee;
use App\Models\EmployeeRequest;
use App\Models\GatePass;
use App\Models\SupplierVehicleCheck;
use App\Services\GatePassService;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Infolists\Components\TextEntry;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Text;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\HtmlString;
use UnitEnum;

/**
 * Pemeriksaan keluar-masuk di pos security: dinas luar, izin keluar, pengiriman barang, dan lainnya.
 */
class GatePassResource extends Resource
{
    protected static ?string $model = GatePass::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedShieldCheck;

    protected static string|UnitEnum|null $navigationGroup = 'Absensi';

    protected static ?string $navigationLabel = 'Keluar-Masuk (Security)';

    protected static ?string $modelLabel = 'catatan keluar-masuk';

    protected static ?string $pluralModelLabel = 'Keluar-Masuk';

    protected static ?string $slug = 'keluar-masuk';

    protected static ?int $navigationSort = 40;

    public static function getNavigationBadge(): ?string
    {
        $outside = GatePass::query()->outside()->count();

        return $outside > 0 ? (string) $outside : null;
    }

    public static function getNavigationBadgeTooltip(): ?string
    {
        return 'Masih di luar';
    }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->with(['employee.department', 'outBy', 'inBy', 'attachments', 'employeeRequest']);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('out_at', 'desc')
            ->emptyStateHeading('Belum ada catatan keluar-masuk')
            ->emptyStateDescription('Security mencatat setiap orang atau kendaraan yang keluar dari tombol "Catat keluar", lalu "Catat kembali" saat kembali.')
            ->columns([
                TextColumn::make('person_name')->label('Nama')->searchable()->weight('medium')
                    ->description(fn (GatePass $record): string => $record->employee?->department?->name ?? ($record->driver_name !== null ? 'Sopir: '.$record->driver_name : $record->code)),
                TextColumn::make('kind')->label('Jenis')->badge()
                    ->description(fn (GatePass $record): ?string => $record->without_permit ? 'Tanpa izin di sistem' : null),
                TextColumn::make('vehicle_plate')->label('Kendaraan')->searchable()->placeholder('Tanpa kendaraan')
                    ->description(fn (GatePass $record): ?string => $record->vehicle_type === GateVehicleType::None ? null
                        : $record->vehicle_type->getLabel().($record->is_company_vehicle ? ' kantor' : '').($record->delivery_note_number !== null ? ' · SJ '.$record->delivery_note_number : '')),
                TextColumn::make('destination')->label('Tujuan')->limit(30)
                    ->description(fn (GatePass $record): string => str($record->purpose)->limit(40)->toString()),
                TextColumn::make('out_at')->label('Keluar')->dateTime('j M H:i')->sortable(),
                TextColumn::make('in_at')->label('Kembali')->badge()
                    ->state(fn (GatePass $record): string => $record->in_at?->format('j M H:i') ?? 'Masih di luar')
                    ->color(fn (GatePass $record): string => $record->isOutside() ? 'warning' : 'success'),
            ])
            ->filters([
                TernaryFilter::make('outside')->label('Status')->placeholder('Semua')->trueLabel('Masih di luar')->falseLabel('Sudah kembali')
                    ->queries(true: fn (Builder $query) => $query->whereNull('in_at'), false: fn (Builder $query) => $query->whereNotNull('in_at')),
                SelectFilter::make('kind')->label('Jenis')->options(GatePassKind::class),
                TernaryFilter::make('without_permit')->label('Tanpa izin di sistem'),
                Filter::make('today')->label('Hari ini')->query(fn (Builder $query) => $query->whereDate('out_at', today())),
            ])
            ->recordActions([
                ViewAction::make()->label('Lihat'),
                self::checkInAction(),
            ]);
    }

    public static function infolist(Schema $schema): Schema
    {
        return $schema
            ->columns(3)
            ->components([
                Section::make('Keluar-masuk')
                    ->columnSpan(2)
                    ->columns(2)
                    ->schema([
                        TextEntry::make('code')->label('Nomor'),
                        TextEntry::make('kind')->label('Jenis')->badge(),
                        TextEntry::make('person_name')->label('Nama')
                            ->formatStateUsing(fn (GatePass $record): string => $record->person_name.($record->employee?->department !== null ? ' · '.$record->employee->department->name : '')),
                        TextEntry::make('permit')->label('Dasar izin')
                            ->state(fn (GatePass $record): string => match (true) {
                                $record->employeeRequest !== null => $record->employeeRequest->code.' (disetujui)',
                                $record->without_permit => 'Tidak ada izin/dinas luar yang disetujui',
                                default => 'Tidak perlu',
                            })
                            ->color(fn (GatePass $record): ?string => $record->without_permit ? 'danger' : null),
                        TextEntry::make('vehicle_type')->label('Kendaraan')
                            ->formatStateUsing(fn (GatePass $record): string => $record->vehicle_type->getLabel().($record->vehicle_plate !== null ? ' · '.$record->vehicle_plate : '').($record->is_company_vehicle ? ' (kantor)' : '')),
                        TextEntry::make('driver_name')->label('Sopir')->placeholder('-'),
                        TextEntry::make('delivery_note_number')->label('No. surat jalan')->placeholder('-'),
                        TextEntry::make('destination')->label('Tujuan'),
                        TextEntry::make('purpose')->label('Keperluan')->columnSpanFull(),
                        TextEntry::make('goods')->label('Barang bawaan')->placeholder('-')->columnSpanFull(),
                        TextEntry::make('out_at')->label('Keluar')->dateTime('d M Y H:i')
                            ->helperText(fn (GatePass $record): string => 'Dicatat '.($record->outBy?->name ?? '-').($record->out_note !== null ? ' · '.$record->out_note : '')),
                        TextEntry::make('in_at')->label('Kembali')->dateTime('d M Y H:i')->placeholder('Masih di luar')
                            ->helperText(fn (GatePass $record): ?string => $record->in_at === null ? null : 'Dicatat '.($record->inBy?->name ?? '-').($record->in_note !== null ? ' · '.$record->in_note : '')),
                    ]),
                Section::make('Foto')
                    ->columnSpan(1)
                    ->schema([
                        TextEntry::make('photos')->hiddenLabel()->html()
                            ->state(fn (GatePass $record): string => self::photoGallery($record)),
                    ]),
            ]);
    }

    /**
     * Foto pemeriksaan ditampilkan langsung di halaman; klik foto untuk membuka ukuran penuh.
     */
    public static function photoGallery(GatePass|SupplierVehicleCheck $record): string
    {
        if ($record->attachments->isEmpty()) {
            return 'Tidak ada foto';
        }

        return '<div style="display:grid;gap:1rem">'.$record->attachments
            ->map(fn (Attachment $attachment): string => '<figure style="margin:0">'
                .'<a target="_blank" href="'.e(route('attachments.show', $attachment)).'">'
                .'<img src="'.e(route('attachments.show', $attachment)).'" alt="" loading="lazy" style="width:100%;max-height:260px;object-fit:cover;border-radius:.75rem">'
                .'</a><figcaption style="margin-top:.35rem;font-size:.85rem">'.e(pathinfo($attachment->original_name, PATHINFO_FILENAME)).'</figcaption></figure>')
            ->implode('').'</div>';
    }

    public static function checkOutAction(): Action
    {
        return Action::make('checkOut')
            ->label('Catat keluar')
            ->icon(Heroicon::OutlinedArrowRightStartOnRectangle)
            ->visible(fn (): bool => GatePassService::canRecord(auth()->user()))
            ->modalWidth('2xl')
            ->modalDescription('Untuk karyawan dinas luar / izin, sistem otomatis mencocokkan dengan pengajuan yang sudah disetujui. Bila tidak ada, tetap dicatat dan HRD + atasannya diberi tahu.')
            ->schema([
                Select::make('kind')->label('Jenis keluar')->options(GatePassKind::class)->required()->live()->default(GatePassKind::FieldDuty->value),
                Select::make('employee_id')->label('Karyawan')->searchable()->live()
                    ->options(fn (): array => Employee::query()->where('is_active', true)->orderBy('name')->get()
                        ->mapWithKeys(fn (Employee $employee): array => [$employee->id => "{$employee->name} ({$employee->nik})"])->all())
                    ->required(fn (Get $get): bool => self::kindFrom($get('kind'))?->requestKind() !== null)
                    ->helperText(fn (Get $get): ?HtmlString => self::permitHint($get('employee_id'), self::kindFrom($get('kind')))),
                TextInput::make('person_name')->label('Nama (bila bukan karyawan, misalnya sopir ekspedisi)')->maxLength(120)
                    ->visible(fn (Get $get): bool => blank($get('employee_id'))),
                Section::make('Kendaraan')->compact()->schema([
                    Grid::make(2)->schema([
                        Select::make('vehicle_type')->label('Kendaraan')->options(GateVehicleType::class)->required()->live()->default(GateVehicleType::None->value),
                        TextInput::make('vehicle_plate')->label('Nomor polisi')->maxLength(20)->placeholder('B 1234 XYZ')
                            ->visible(fn (Get $get): bool => self::vehicleFrom($get('vehicle_type')) !== GateVehicleType::None),
                        Toggle::make('is_company_vehicle')->label('Kendaraan kantor')
                            ->visible(fn (Get $get): bool => self::vehicleFrom($get('vehicle_type')) !== GateVehicleType::None),
                        TextInput::make('driver_name')->label('Nama sopir')->maxLength(120)
                            ->visible(fn (Get $get): bool => self::vehicleFrom($get('vehicle_type')) !== GateVehicleType::None),
                        TextInput::make('delivery_note_number')->label('No. surat jalan')->maxLength(60)
                            ->visible(fn (Get $get): bool => self::kindFrom($get('kind')) === GatePassKind::Delivery),
                    ]),
                ]),
                TextInput::make('destination')->label('Tujuan')->required()->maxLength(150),
                Textarea::make('purpose')->label('Keperluan')->required()->maxLength(1000)->rows(2),
                Textarea::make('goods')->label('Barang yang dibawa (boleh kosong)')->maxLength(1000)->rows(2),
                Text::make('Foto: mobil/truk wajib foto bagian dalam; pengiriman wajib foto surat jalan.'),
                Grid::make(2)->schema(collect(GatePassService::PHOTO_SLOTS)
                    ->map(fn (string $label, string $slot): FileUpload => self::photoField("photos.{$slot}", 'Foto '.mb_strtolower($label)))
                    ->values()->all()),
                Textarea::make('note')->label('Catatan pemeriksaan (boleh kosong)')->maxLength(1000)->rows(2),
            ])
            ->action(function (array $data, GatePassService $service): void {
                $pass = $service->checkOut($data, self::uploaded($data), auth()->user());

                Notification::make()->title("{$pass->person_name} dicatat keluar")
                    ->body($pass->without_permit ? 'Tidak ada izin yang disetujui. HRD dan atasannya sudah diberi tahu.' : null)
                    ->color($pass->without_permit ? 'warning' : 'success')->send();
            });
    }

    public static function checkInAction(): Action
    {
        return Action::make('checkIn')
            ->label('Catat kembali')
            ->icon(Heroicon::OutlinedArrowLeftEndOnRectangle)
            ->color('success')
            ->visible(fn (GatePass $record): bool => $record->isOutside() && GatePassService::canRecord(auth()->user()))
            ->modalHeading(fn (GatePass $record): string => "Catat kembali: {$record->person_name}")
            ->schema(fn (GatePass $record): array => [
                Text::make($record->vehicle_type->needsCabinPhoto() ? 'Periksa dan foto bagian dalam kendaraan sebelum masuk.' : 'Periksa barang bawaan sebelum masuk.'),
                Grid::make(2)->schema([
                    self::photoField('photos.cabin', 'Foto dalam kendaraan')->required($record->vehicle_type->needsCabinPhoto()),
                    self::photoField('photos.goods', 'Foto barang bawaan'),
                ]),
                Textarea::make('note')->label('Catatan (boleh kosong)')->maxLength(1000)->rows(2),
            ])
            ->action(function (GatePass $record, array $data, GatePassService $service): void {
                $service->checkIn($record, auth()->user(), $data['note'] ?? null, self::uploaded($data));
                Notification::make()->title("{$record->person_name} sudah kembali")->success()->send();
            });
    }

    /**
     * Izin keluar dan dinas luar yang disetujui untuk hari ini.
     */
    public static function permitsAction(): Action
    {
        return Action::make('permits')
            ->label('Izin hari ini')
            ->icon(Heroicon::OutlinedClipboardDocumentCheck)
            ->color('gray')
            ->modalSubmitAction(false)
            ->modalCancelActionLabel('Tutup')
            ->modalHeading('Izin keluar & dinas luar yang disetujui hari ini')
            ->modalContent(fn (GatePassService $service) => view('filament.gate-passes.permits', ['permits' => $service->permitsOn(today()->toImmutable())]));
    }

    private static function photoField(string $name, string $label): FileUpload
    {
        return FileUpload::make($name)->label($label)->image()->maxSize(4096)->storeFiles(false);
    }

    private static function permitHint(mixed $employeeId, ?GatePassKind $kind): ?HtmlString
    {
        if (blank($employeeId) || $kind?->requestKind() === null) {
            return null;
        }

        $permit = EmployeeRequest::query()->where('employee_id', $employeeId)->where('kind', $kind->requestKind())
            ->where('status', 'disetujui')->whereDate('start_date', '<=', today())->whereDate('end_date', '>=', today())->latest('id')->first();

        return new HtmlString($permit === null
            ? '<span style="color:#b42318">Tidak ada '.e(mb_strtolower($kind->getLabel())).' yang disetujui hari ini. Tetap bisa dicatat, HRD akan diberi tahu.</span>'
            : '<span style="color:#2f6b2a">Ada '.e(mb_strtolower($kind->getLabel())).' disetujui: '.e($permit->code).' · '.e(str($permit->reason)->limit(60)).'</span>');
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, UploadedFile>
     */
    private static function uploaded(array $data): array
    {
        $files = [];

        foreach ((array) ($data['photos'] ?? []) as $slot => $value) {
            $file = is_array($value) ? collect($value)->first(fn ($item): bool => $item instanceof UploadedFile) : $value;

            if ($file instanceof UploadedFile) {
                $files[$slot] = $file;
            }
        }

        return $files;
    }

    private static function kindFrom(mixed $state): ?GatePassKind
    {
        return $state instanceof GatePassKind ? $state : GatePassKind::tryFrom((string) $state);
    }

    private static function vehicleFrom(mixed $state): ?GateVehicleType
    {
        return $state instanceof GateVehicleType ? $state : GateVehicleType::tryFrom((string) $state);
    }

    public static function getPages(): array
    {
        return [
            'index' => ManageGatePasses::route('/'),
            'view' => ViewGatePass::route('/{record}'),
        ];
    }
}
