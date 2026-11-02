<?php

namespace App\Filament\Resources\EmployeeBiodata;

use App\Enums\BiodataStatus;
use App\Exceptions\BusinessRuleException;
use App\Filament\Resources\EmployeeBiodata\Pages\ListEmployeeBiodata;
use App\Filament\Resources\EmployeeBiodata\Pages\ViewEmployeeBiodata;
use App\Models\EmployeeBiodata;
use App\Services\EmployeeBiodataService;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\Textarea;
use Filament\Infolists\Components\ImageEntry;
use Filament\Infolists\Components\TextEntry;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use UnitEnum;

/**
 * Biodata yang diisi karyawan sendiri. HRD memeriksa, memverifikasi, meminta perbaikan, atau menolak pendaftaran mandiri.
 */
class EmployeeBiodataResource extends Resource
{
    protected static ?string $model = EmployeeBiodata::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedIdentification;

    protected static string|UnitEnum|null $navigationGroup = 'Karyawan';

    protected static ?string $navigationLabel = 'Biodata & Pendaftaran';

    protected static ?string $modelLabel = 'biodata';

    protected static ?string $pluralModelLabel = 'Biodata Karyawan';

    protected static ?string $slug = 'biodata-karyawan';

    protected static ?int $navigationSort = 15;

    public static function getNavigationBadge(): ?string
    {
        $waiting = EmployeeBiodata::query()->where('status', BiodataStatus::Submitted)->count();

        return $waiting > 0 ? (string) $waiting : null;
    }

    public static function getNavigationBadgeTooltip(): ?string
    {
        return 'Menunggu verifikasi';
    }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->with(['employee.department', 'employee.user', 'ktpPhoto', 'verifiedBy']);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('updated_at', 'desc')
            ->emptyStateHeading('Belum ada biodata')
            ->emptyStateDescription('Karyawan mendaftar sendiri di halaman Daftar (web atau aplikasi HP) dengan NIK dari HRD, lalu mengisi biodata di sini.')
            ->columns([
                TextColumn::make('employee.name')->label('Karyawan')->searchable()->weight('medium')
                    ->description(fn (EmployeeBiodata $record): string => $record->employee->nik.' · '.($record->employee->department?->name ?? '-')),
                TextColumn::make('status')->label('Status')->badge(),
                TextColumn::make('self_registered')->label('Akun')
                    ->state(fn (EmployeeBiodata $record): string => $record->employee->user?->self_registered_at !== null ? 'Daftar sendiri' : 'Dibuat HRD')
                    ->color(fn (EmployeeBiodata $record): string => $record->employee->user?->self_registered_at !== null ? 'warning' : 'gray')
                    ->badge(),
                TextColumn::make('submitted_at')->label('Dikirim')->dateTime('d M Y H:i')->placeholder('Belum')->sortable(),
                TextColumn::make('verified_at')->label('Diverifikasi')->dateTime('d M Y')->placeholder('-')
                    ->description(fn (EmployeeBiodata $record): ?string => $record->verifiedBy?->name),
            ])
            ->filters([
                SelectFilter::make('status')->label('Status')->options(BiodataStatus::class),
                TernaryFilter::make('self_registered')->label('Akun daftar sendiri')
                    ->queries(
                        true: fn (Builder $query) => $query->whereHas('employee.user', fn (Builder $user) => $user->whereNotNull('self_registered_at')),
                        false: fn (Builder $query) => $query->whereDoesntHave('employee.user', fn (Builder $user) => $user->whereNotNull('self_registered_at')),
                    ),
            ])
            ->recordActions([ViewAction::make()->label('Periksa')]);
    }

    public static function infolist(Schema $schema): Schema
    {
        return $schema
            ->columns(3)
            ->components([
                Section::make('Data diri')
                    ->columnSpan(2)
                    ->columns(2)
                    ->schema([
                        TextEntry::make('employee.name')->label('Nama')
                            ->formatStateUsing(fn (EmployeeBiodata $record): string => "{$record->employee->name} (NIK {$record->employee->nik})"),
                        TextEntry::make('status')->label('Status')->badge()
                            ->helperText(fn (EmployeeBiodata $record): ?string => $record->review_note === null ? null : 'Catatan HRD: '.$record->review_note),
                        TextEntry::make('ktp_number')->label('NIK KTP')->placeholder('-'),
                        TextEntry::make('employee.gender')->label('Jenis kelamin')
                            ->formatStateUsing(fn (?string $state): string => EmployeeBiodata::GENDERS[$state] ?? '-')->placeholder('-'),
                        TextEntry::make('birth')->label('Tempat, tanggal lahir')
                            ->state(fn (EmployeeBiodata $record): string => ($record->birth_place ?? '-').', '.($record->employee->birth_date?->translatedFormat('d F Y') ?? '-')),
                        TextEntry::make('religion')->label('Agama')->formatStateUsing(fn (?string $state): string => EmployeeBiodata::RELIGIONS[$state] ?? '-')->placeholder('-'),
                        TextEntry::make('marital_status')->label('Status perkawinan')
                            ->formatStateUsing(fn (EmployeeBiodata $record): string => (EmployeeBiodata::MARITAL_STATUSES[$record->marital_status] ?? '-').' · '.$record->children_count.' anak')->placeholder('-'),
                        TextEntry::make('last_education')->label('Pendidikan terakhir')
                            ->formatStateUsing(fn (EmployeeBiodata $record): string => (EmployeeBiodata::EDUCATIONS[$record->last_education] ?? '-').($record->blood_type !== null ? ' · Gol. darah '.$record->blood_type : ''))->placeholder('-'),
                        TextEntry::make('employee.phone')->label('No. HP')->placeholder('-'),
                        TextEntry::make('employee.email')->label('Email')->placeholder('-'),
                        TextEntry::make('ktp_address')->label('Alamat KTP')->placeholder('-'),
                        TextEntry::make('domicile_address')->label('Alamat tinggal')->placeholder('-'),
                        TextEntry::make('emergency')->label('Kontak darurat')
                            ->state(fn (EmployeeBiodata $record): string => $record->emergency_name === null ? '-' : "{$record->emergency_name} ({$record->emergency_relation}) · {$record->emergency_phone}"),
                        TextEntry::make('bank')->label('Rekening BCA')
                            ->state(fn (EmployeeBiodata $record): string => $record->bank_account_number === null ? '-' : "{$record->bank_account_number} a.n. {$record->bank_account_name}"),
                        TextEntry::make('npwp')->label('NPWP')->placeholder('-'),
                        TextEntry::make('bpjs')->label('BPJS Kesehatan / Ketenagakerjaan')
                            ->state(fn (EmployeeBiodata $record): string => ($record->bpjs_health_number ?? '-').' / '.($record->bpjs_employment_number ?? '-')),
                    ]),
                Section::make('Foto KTP')
                    ->columnSpan(1)
                    ->schema([
                        ImageEntry::make('ktp')->hiddenLabel()->imageHeight(220)
                            ->state(fn (EmployeeBiodata $record): ?string => $record->ktpPhoto === null ? null : route('attachments.show', $record->ktpPhoto))
                            ->url(fn (EmployeeBiodata $record): ?string => $record->ktpPhoto === null ? null : route('attachments.show', $record->ktpPhoto), shouldOpenInNewTab: true)
                            ->placeholder('Belum ada foto KTP'),
                        TextEntry::make('submitted_at')->label('Dikirim')->dateTime('d M Y H:i')->placeholder('Belum dikirim'),
                        TextEntry::make('verified_at')->label('Diverifikasi')->dateTime('d M Y H:i')->placeholder('-')
                            ->helperText(fn (EmployeeBiodata $record): ?string => $record->verifiedBy?->name),
                    ]),
            ]);
    }

    public static function verifyAction(): Action
    {
        return Action::make('verify')
            ->label('Verifikasi')
            ->icon(Heroicon::OutlinedCheckBadge)
            ->color('success')
            ->visible(fn (EmployeeBiodata $record): bool => $record->status === BiodataStatus::Submitted)
            ->requiresConfirmation()
            ->modalDescription(fn (EmployeeBiodata $record): string => 'Pastikan data sesuai KTP. '
                .($record->employee->user?->self_registered_at !== null ? 'Setelah diverifikasi, akun karyawan ini bisa memakai semua menu. ' : '')
                .'NPWP dan rekening akan disalin ke profil gaji bila di sana masih kosong.')
            ->action(function (EmployeeBiodata $record, EmployeeBiodataService $service): void {
                self::run(fn () => $service->verify($record, auth()->user()), 'Biodata diverifikasi');
            });
    }

    public static function requestRevisionAction(): Action
    {
        return Action::make('requestRevision')
            ->label('Minta perbaiki')
            ->icon(Heroicon::OutlinedArrowUturnLeft)
            ->color('warning')
            ->visible(fn (EmployeeBiodata $record): bool => $record->status === BiodataStatus::Submitted)
            ->schema([Textarea::make('note')->label('Apa yang perlu diperbaiki?')->required()->maxLength(500)->rows(3)])
            ->action(function (EmployeeBiodata $record, array $data, EmployeeBiodataService $service): void {
                self::run(fn () => $service->requestRevision($record, auth()->user(), $data['note']), 'Dikembalikan ke karyawan untuk diperbaiki');
            });
    }

    public static function rejectRegistrationAction(): Action
    {
        return Action::make('rejectRegistration')
            ->label('Tolak pendaftaran')
            ->icon(Heroicon::OutlinedUserMinus)
            ->color('danger')
            ->visible(fn (EmployeeBiodata $record): bool => $record->employee->user?->self_registered_at !== null && $record->status !== BiodataStatus::Verified)
            ->requiresConfirmation()
            ->modalDescription('Gunakan bila yang mendaftar bukan karyawan bersangkutan. Akun dan biodatanya dihapus, NIK ini bisa didaftarkan lagi.')
            ->action(function (EmployeeBiodata $record, EmployeeBiodataService $service): void {
                $name = $record->employee->name;
                self::run(fn () => $service->rejectRegistration($record), "Pendaftaran atas nama {$name} ditolak dan akunnya dihapus");
            })
            ->successRedirectUrl(fn (): string => self::getUrl('index'));
    }

    private static function run(callable $callback, string $success): void
    {
        try {
            $callback();
            Notification::make()->title($success)->success()->send();
        } catch (BusinessRuleException $exception) {
            Notification::make()->title($exception->getMessage())->danger()->send();
        }
    }

    public static function getPages(): array
    {
        return [
            'index' => ListEmployeeBiodata::route('/'),
            'view' => ViewEmployeeBiodata::route('/{record}'),
        ];
    }
}
