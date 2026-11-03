<?php

namespace App\Filament\Resources\GuestVisits;

use App\Enums\GuestVisitSource;
use App\Enums\GuestVisitStatus;
use App\Filament\Resources\GuestVisits\Pages\ListGuestVisits;
use App\Filament\Resources\GuestVisits\Pages\ViewGuestVisit;
use App\Models\Employee;
use App\Models\GuestVisit;
use App\Services\GuestVisitService;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\TimePicker;
use Filament\Forms\Components\Toggle;
use Filament\Infolists\Components\TextEntry;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use UnitEnum;

/**
 * Kunjungan customer ke perusahaan, dari form website atau dicatat HRD/IT. Hanya HRD dan Tim IT yang bisa membuka.
 */
class GuestVisitResource extends Resource
{
    protected static ?string $model = GuestVisit::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedBuildingOffice2;

    protected static string|UnitEnum|null $navigationGroup = 'Aset & Umum';

    protected static ?string $navigationLabel = 'Customer Visit';

    protected static ?string $modelLabel = 'kunjungan customer';

    protected static ?string $pluralModelLabel = 'Customer Visit';

    protected static ?string $slug = 'customer-visit';

    protected static ?int $navigationSort = 5;

    protected static ?string $recordTitleAttribute = 'company_name';

    public static function getNavigationBadge(): ?string
    {
        $today = GuestVisit::query()->where('status', GuestVisitStatus::Scheduled)->whereDate('planned_at', today())->count();

        return $today > 0 ? (string) $today : null;
    }

    public static function getNavigationBadgeTooltip(): ?string
    {
        return 'Dijadwalkan hari ini';
    }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->with(['hostEmployee', 'createdBy', 'updatedBy']);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('planned_at', 'desc')
            ->emptyStateHeading('Belum ada kunjungan customer')
            ->emptyStateDescription('Bagikan tautan form kunjungan ke customer (tombol "Tautan form"), atau catat sendiri dari tombol "Catat kunjungan".')
            ->columns([
                TextColumn::make('planned_at')->label('Jadwal')->dateTime('D, j M Y · H:i')->sortable()
                    ->description(fn (GuestVisit $record): string => $record->code),
                TextColumn::make('company_name')->label('Perusahaan')->searchable()->weight('medium')
                    ->description(fn (GuestVisit $record): string => $record->visitor_name.' · '.$record->visitor_count.' orang'),
                TextColumn::make('host_name')->label('Bertemu')->searchable()
                    ->description(fn (GuestVisit $record): ?string => $record->hostEmployee?->name),
                TextColumn::make('purpose')->label('Keperluan')->limit(40)->wrap(),
                TextColumn::make('status')->label('Status')->badge()
                    ->description(fn (GuestVisit $record): string => $record->source->getLabel()),
            ])
            ->filters([
                SelectFilter::make('status')->label('Status')->options(GuestVisitStatus::class),
                SelectFilter::make('source')->label('Sumber')->options(GuestVisitSource::class),
                Filter::make('today')->label('Hari ini')->query(fn (Builder $query) => $query->whereDate('planned_at', today())),
                Filter::make('upcoming')->label('Akan datang')->query(fn (Builder $query) => $query->where('planned_at', '>=', today())),
            ])
            ->recordActions([
                ViewAction::make()->label('Lihat'),
                self::statusAction(GuestVisitStatus::Arrived),
                self::statusAction(GuestVisitStatus::Finished),
                self::editAction(),
            ]);
    }

    public static function infolist(Schema $schema): Schema
    {
        return $schema
            ->columns(3)
            ->components([
                Section::make('Tamu')
                    ->icon(Heroicon::OutlinedUserGroup)
                    ->columnSpan(2)
                    ->columns(2)
                    ->schema([
                        TextEntry::make('visitor_name')->label('Nama'),
                        TextEntry::make('company_name')->label('Perusahaan'),
                        TextEntry::make('phone')->label('No. HP / WhatsApp')
                            ->url(fn (GuestVisit $record): string => 'https://wa.me/'.preg_replace('/^0/', '62', preg_replace('/\D/', '', $record->phone)), shouldOpenInNewTab: true),
                        TextEntry::make('email')->label('Email')->placeholder('-'),
                        TextEntry::make('visitor_count')->label('Jumlah orang')->suffix(' orang'),
                        TextEntry::make('vehicle_plate')->label('Plat kendaraan')->placeholder('-'),
                        TextEntry::make('purpose')->label('Keperluan')->columnSpanFull(),
                        TextEntry::make('internal_note')->label('Catatan internal')->placeholder('-')->columnSpanFull(),
                    ]),
                Section::make('Kunjungan')
                    ->icon(Heroicon::OutlinedCalendarDays)
                    ->columnSpan(1)
                    ->schema([
                        TextEntry::make('status')->label('Status')->badge(),
                        TextEntry::make('planned_at')->label('Jadwal')->dateTime('l, j F Y · H:i'),
                        TextEntry::make('host_name')->label('Ingin bertemu')
                            ->helperText(fn (GuestVisit $record): ?string => $record->hostEmployee !== null ? 'Karyawan: '.$record->hostEmployee->name : null),
                        TextEntry::make('arrived_at')->label('Datang')->dateTime('j M Y H:i')->placeholder('-'),
                        TextEntry::make('left_at')->label('Selesai')->dateTime('j M Y H:i')->placeholder('-'),
                        TextEntry::make('source')->label('Sumber')
                            ->formatStateUsing(fn (GuestVisit $record): string => $record->source->getLabel().' · '.$record->created_at->translatedFormat('j M Y H:i').($record->createdBy !== null ? ' oleh '.$record->createdBy->name : '')),
                        TextEntry::make('code')->label('Nomor kunjungan'),
                    ]),
            ]);
    }

    /**
     * @return list<mixed>
     */
    public static function formFields(): array
    {
        return [
            Grid::make(2)->schema([
                TextInput::make('visitor_name')->label('Nama tamu')->required()->minLength(3)->maxLength(120),
                TextInput::make('company_name')->label('Perusahaan')->required()->minLength(2)->maxLength(150),
                TextInput::make('phone')->label('No. HP / WhatsApp')->tel()->required()->regex('/^[0-9+()\s-]{8,20}$/'),
                TextInput::make('email')->label('Email')->email()->maxLength(150),
                TextInput::make('visitor_count')->label('Jumlah orang')->integer()->minValue(1)->maxValue(50)->default(1)->required(),
                TextInput::make('vehicle_plate')->label('Plat kendaraan')->maxLength(20),
                TextInput::make('host_name')->label('Ingin bertemu dengan')->required()->minLength(2)->maxLength(150),
                Select::make('host_employee_id')->label('Karyawan yang dituju (boleh kosong)')->searchable()
                    ->options(fn (): array => Employee::query()->where('is_active', true)->orderBy('name')->pluck('name', 'id')->all()),
                DatePicker::make('visit_date')->label('Tanggal')->required()->native(false)->displayFormat('d M Y'),
                TimePicker::make('visit_time')->label('Jam')->seconds(false)->required(),
            ]),
            Textarea::make('purpose')->label('Keperluan')->required()->minLength(5)->maxLength(2000)->rows(3),
            Textarea::make('internal_note')->label('Catatan internal (tidak terlihat customer)')->maxLength(2000)->rows(2),
        ];
    }

    public static function createAction(): Action
    {
        return Action::make('create')
            ->label('Catat kunjungan')
            ->icon(Heroicon::OutlinedPlus)
            ->visible(fn (): bool => GuestVisitService::canManage(auth()->user()))
            ->modalHeading('Catat kunjungan customer')
            ->modalWidth('3xl')
            ->fillForm(['visit_date' => today()->toDateString(), 'visit_time' => '10:00', 'visitor_count' => 1])
            ->schema(self::formFields())
            ->action(function (array $data, GuestVisitService $service): void {
                $visit = $service->record($data, auth()->user());
                Notification::make()->title("Kunjungan {$visit->company_name} dicatat")->success()->send();
            });
    }

    public static function editAction(): Action
    {
        return Action::make('edit')
            ->label('Ubah')
            ->icon(Heroicon::OutlinedPencilSquare)
            ->color('gray')
            ->visible(fn (): bool => GuestVisitService::canManage(auth()->user()))
            ->modalHeading(fn (GuestVisit $record): string => "Ubah kunjungan {$record->code}")
            ->modalWidth('3xl')
            ->fillForm(fn (GuestVisit $record): array => [
                ...$record->only(['visitor_name', 'company_name', 'phone', 'email', 'visitor_count', 'vehicle_plate', 'host_name', 'host_employee_id', 'purpose', 'internal_note']),
                'visit_date' => $record->planned_at->toDateString(),
                'visit_time' => $record->planned_at->format('H:i'),
            ])
            ->schema(self::formFields())
            ->action(function (GuestVisit $record, array $data, GuestVisitService $service): void {
                $service->update($record, $data, auth()->user());
                Notification::make()->title('Kunjungan diperbarui')->success()->send();
            });
    }

    public static function statusAction(GuestVisitStatus $status): Action
    {
        $from = match ($status) {
            GuestVisitStatus::Arrived, GuestVisitStatus::Cancelled => GuestVisitStatus::Scheduled,
            default => GuestVisitStatus::Arrived,
        };

        return Action::make('status_'.$status->value)
            ->label(match ($status) {
                GuestVisitStatus::Arrived => 'Tamu datang',
                GuestVisitStatus::Finished => 'Selesai',
                default => 'Batalkan',
            })
            ->icon(match ($status) {
                GuestVisitStatus::Arrived => Heroicon::OutlinedArrowRightEndOnRectangle,
                GuestVisitStatus::Finished => Heroicon::OutlinedCheckCircle,
                default => Heroicon::OutlinedXCircle,
            })
            ->color($status === GuestVisitStatus::Cancelled ? 'danger' : 'success')
            ->requiresConfirmation($status === GuestVisitStatus::Cancelled)
            ->visible(fn (GuestVisit $record): bool => $record->status === $from && GuestVisitService::canManage(auth()->user()))
            ->action(function (GuestVisit $record, GuestVisitService $service) use ($status): void {
                $service->changeStatus($record, $status, auth()->user());
                Notification::make()->title("{$record->company_name}: {$status->getLabel()}")->success()->send();
            });
    }

    public static function formLinkAction(): Action
    {
        return Action::make('formLink')
            ->label('Tautan form')
            ->icon(Heroicon::OutlinedLink)
            ->color('gray')
            ->modalHeading('Tautan form kunjungan customer')
            ->modalDescription('Kirim tautan ini ke customer lewat WhatsApp atau email, atau tempel di website perusahaan. Customer mengisi tanpa login dan datanya langsung masuk ke sini.')
            ->modalSubmitAction(false)
            ->modalCancelActionLabel('Tutup')
            ->schema([
                TextInput::make('url')->label('Tautan')->default(fn (): string => route('guest-visit.form'))->readOnly()->copyable(copyMessage: 'Tautan disalin'),
            ])
            ->extraModalFooterActions([
                Action::make('open')->label('Buka form')->icon(Heroicon::OutlinedArrowTopRightOnSquare)->url(fn (): string => route('guest-visit.form'), shouldOpenInNewTab: true),
            ]);
    }

    public static function formSettingsAction(): Action
    {
        return Action::make('formSettings')
            ->label('Atur form')
            ->icon(Heroicon::OutlinedCog6Tooth)
            ->color('gray')
            ->visible(fn (): bool => GuestVisitService::canManage(auth()->user()))
            ->modalHeading('Atur form kunjungan customer')
            ->modalDescription('Perubahan langsung tampil di form website.')
            ->fillForm(fn (): array => GuestVisitService::formSettings())
            ->schema([
                Toggle::make('is_open')->label('Form dibuka untuk umum')->helperText('Matikan bila sementara tidak menerima kunjungan.'),
                TextInput::make('title')->label('Judul form')->required()->maxLength(120),
                Textarea::make('intro')->label('Keterangan pembuka')->maxLength(1000)->rows(3),
                Textarea::make('success_message')->label('Pesan setelah terkirim')->required()->maxLength(500)->rows(2),
                Grid::make(2)->schema([
                    Toggle::make('ask_email')->label('Tanyakan email'),
                    Toggle::make('ask_vehicle')->label('Tanyakan plat kendaraan'),
                ]),
            ])
            ->action(function (array $data, GuestVisitService $service): void {
                $service->saveFormSettings($data, auth()->user());
                Notification::make()->title('Pengaturan form disimpan')->success()->send();
            });
    }

    public static function getPages(): array
    {
        return [
            'index' => ListGuestVisits::route('/'),
            'view' => ViewGuestVisit::route('/{record}'),
        ];
    }
}
