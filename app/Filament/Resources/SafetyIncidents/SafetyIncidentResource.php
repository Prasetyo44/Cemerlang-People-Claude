<?php

namespace App\Filament\Resources\SafetyIncidents;

use App\Enums\IncidentSeverity;
use App\Enums\IncidentStatus;
use App\Filament\Resources\SafetyIncidents\Pages\ListSafetyIncidents;
use App\Filament\Resources\SafetyIncidents\Pages\ViewSafetyIncident;
use App\Models\Attachment;
use App\Models\Department;
use App\Models\Employee;
use App\Models\SafetyIncident;
use App\Models\User;
use App\Services\SafetyService;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Infolists\Components\TextEntry;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\HtmlString;
use UnitEnum;

/**
 * Laporan K3: kecelakaan kerja dan kejadian hampir celaka. Semua karyawan bisa melapor; petugas K3 menindaklanjuti.
 */
class SafetyIncidentResource extends Resource
{
    protected static ?string $model = SafetyIncident::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedExclamationTriangle;

    protected static string|UnitEnum|null $navigationGroup = 'K3';

    protected static ?string $modelLabel = 'laporan K3';

    protected static ?string $pluralModelLabel = 'Laporan K3';

    protected static ?string $navigationLabel = 'Laporan K3';

    protected static ?string $slug = 'laporan-k3';

    protected static ?int $navigationSort = 10;

    /**
     * @return Builder<SafetyIncident>
     */
    public static function getEloquentQuery(): Builder
    {
        /** @var User $user */
        $user = auth()->user();

        return SafetyService::scopeVisibleTo(parent::getEloquentQuery(), $user)->with(['employee', 'department']);
    }

    public static function getNavigationBadge(): ?string
    {
        if (! SafetyService::isOfficer(auth()->user())) {
            return null;
        }

        $open = SafetyIncident::query()->where('status', IncidentStatus::Reported)->count();

        return $open > 0 ? (string) $open : null;
    }

    public static function getNavigationBadgeColor(): ?string
    {
        return 'danger';
    }

    public static function infolist(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('Kejadian')->columns(4)->columnSpanFull()->schema([
                TextEntry::make('status')->label('Status')->badge(),
                TextEntry::make('severity')->label('Tingkat')->badge(),
                TextEntry::make('occurred_at')->label('Waktu kejadian')->dateTime('j M Y, H:i'),
                TextEntry::make('location')->label('Lokasi'),
                TextEntry::make('employee.name')->label('Korban')->placeholder('Tidak ada korban'),
                TextEntry::make('department.name')->label('Departemen')->placeholder('-'),
                TextEntry::make('reporter.name')->label('Pelapor')->placeholder('-'),
                TextEntry::make('lost_days')->label('Hari kerja hilang')->suffix(' hari'),
                TextEntry::make('description')->label('Kronologi')->columnSpanFull(),
                TextEntry::make('immediate_action')->label('Tindakan saat itu')->placeholder('-')->columnSpanFull(),
                TextEntry::make('photos')->label('Foto')->columnSpanFull()
                    ->state(fn (SafetyIncident $record): ?HtmlString => $record->attachments->isEmpty() ? null : new HtmlString(
                        '<div style="display:flex;gap:8px;flex-wrap:wrap">'.$record->attachments->map(fn (Attachment $attachment): string => '<a href="'.e(route('attachments.show', $attachment)).'" target="_blank"><img src="'.e(route('attachments.show', $attachment)).'" alt="'.e($attachment->original_name).'" style="height:120px;border-radius:10px;object-fit:cover"></a>')->implode('').'</div>'
                    ))
                    ->placeholder('Tidak ada foto'),
            ]),
            Section::make('Tindak lanjut')->columns(2)->columnSpanFull()->schema([
                TextEntry::make('root_cause')->label('Penyebab')->placeholder('Belum diisi'),
                TextEntry::make('corrective_action')->label('Tindakan perbaikan / pencegahan')->placeholder('Belum diisi'),
                TextEntry::make('handler.name')->label('Ditangani oleh')->placeholder('-'),
                TextEntry::make('closed_at')->label('Selesai')->dateTime('j M Y, H:i')->placeholder('-'),
            ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('occurred_at', 'desc')
            ->emptyStateHeading('Belum ada laporan K3')
            ->emptyStateDescription('Laporkan kecelakaan kerja atau kejadian hampir celaka supaya bisa dicegah. Bisa juga dari HP.')
            ->columns([
                TextColumn::make('code')->label('Nomor')->searchable()->weight('medium')
                    ->description(fn (SafetyIncident $record): string => $record->occurred_at->translatedFormat('j M Y, H:i')),
                TextColumn::make('severity')->label('Tingkat')->badge()
                    ->formatStateUsing(fn (IncidentSeverity $state): string => $state->shortLabel()),
                TextColumn::make('location')->label('Lokasi')->wrap()
                    ->description(fn (SafetyIncident $record): string => str($record->description)->limit(60)->toString()),
                TextColumn::make('employee.name')->label('Korban')->placeholder('-')
                    ->description(fn (SafetyIncident $record): ?string => $record->department?->name),
                TextColumn::make('status')->label('Status')->badge(),
            ])
            ->filters([
                SelectFilter::make('status')->label('Status')->options(IncidentStatus::class),
                SelectFilter::make('severity')->label('Tingkat')->options(IncidentSeverity::class),
                SelectFilter::make('department_id')->label('Departemen')->relationship('department', 'name'),
            ])
            ->recordUrl(fn (SafetyIncident $record): string => self::getUrl('view', ['record' => $record]));
    }

    public static function reportAction(): Action
    {
        return Action::make('report')
            ->label('Laporkan kejadian')
            ->icon(Heroicon::OutlinedExclamationTriangle)
            ->color('danger')
            ->visible(fn (): bool => auth()->user()->can('create', SafetyIncident::class))
            ->modalHeading('Laporan K3')
            ->modalDescription('Laporkan juga kejadian hampir celaka. Laporan langsung diterima petugas K3 dan HRD.')
            ->modalWidth('3xl')
            ->schema([
                Select::make('severity')->label('Tingkat kejadian')->options(IncidentSeverity::class)->required()->live(),
                DateTimePicker::make('occurred_at')->label('Waktu kejadian')->native(false)->seconds(false)->default(now())->maxDate(now()->addMinutes(5))->required(),
                TextInput::make('location')->label('Lokasi')->placeholder('Contoh: Mesin filling line 2, gudang bahan baku')->required()->maxLength(150),
                Select::make('employee_id')->label('Korban')->searchable()
                    ->options(fn (): array => Employee::query()->where('is_active', true)->orderBy('name')->get()
                        ->mapWithKeys(fn (Employee $employee): array => [$employee->id => $employee->name.' ('.$employee->nik.')'])->all())
                    ->required(fn (Get $get): bool => filled($get('severity')) && ! in_array($get('severity'), [IncidentSeverity::NearMiss, IncidentSeverity::NearMiss->value], true))
                    ->helperText('Kosongkan bila hampir celaka tanpa korban.'),
                Select::make('department_id')->label('Departemen tempat kejadian')->searchable()
                    ->options(fn (): array => Department::query()->orderBy('name')->pluck('name', 'id')->all())
                    ->helperText('Bila ada korban, otomatis departemen korban.'),
                Textarea::make('description')->label('Kronologi')->placeholder('Apa yang terjadi, bagaimana, bagian tubuh yang terluka')->required()->minLength(10)->maxLength(3000)->rows(4)->columnSpanFull(),
                Textarea::make('immediate_action')->label('Tindakan saat itu')->placeholder('Contoh: diberi P3K, dibawa ke klinik, mesin dimatikan')->maxLength(1000)->rows(2)->columnSpanFull(),
                FileUpload::make('photos')->label('Foto lokasi/kejadian (boleh lebih dari satu)')->image()->multiple()->maxFiles(SafetyService::MAX_PHOTOS)->maxSize(8192)
                    ->storeFiles(false)->columnSpanFull(),
            ])
            ->action(function (array $data, SafetyService $service, Action $action): void {
                $photos = array_values(array_filter((array) ($data['photos'] ?? []), fn (mixed $file): bool => $file instanceof UploadedFile));
                $incident = $service->report($data, $photos, auth()->user());
                Notification::make()->title('Laporan '.$incident->code.' terkirim. Terima kasih sudah melapor.')->success()->send();
                $action->redirect(self::getUrl('view', ['record' => $incident]));
            });
    }

    /**
     * @return array<int, Action>
     */
    public static function workflowActions(): array
    {
        $officer = fn (): bool => SafetyService::isOfficer(auth()->user());

        return [
            Action::make('followUp')->label('Tindak lanjut')->icon(Heroicon::OutlinedWrenchScrewdriver)->color('warning')
                ->visible(fn (SafetyIncident $record): bool => $officer() && $record->status !== IncidentStatus::Closed)
                ->fillForm(fn (SafetyIncident $record): array => [
                    'severity' => $record->severity->value,
                    'root_cause' => $record->root_cause,
                    'corrective_action' => $record->corrective_action,
                    'lost_days' => $record->lost_days,
                ])
                ->schema([
                    Select::make('severity')->label('Tingkat kejadian')->options(IncidentSeverity::class)->required(),
                    TextInput::make('lost_days')->label('Hari kerja hilang')->numeric()->integer()->minValue(0)->maxValue(365)->suffix('hari')->required(),
                    Textarea::make('root_cause')->label('Penyebab')->placeholder('Contoh: pelindung mesin dilepas, lantai licin karena tumpahan')->rows(3)->maxLength(2000),
                    Textarea::make('corrective_action')->label('Tindakan perbaikan / pencegahan')->placeholder('Contoh: pasang kembali pelindung, briefing operator, tambah rambu')->rows(3)->maxLength(2000),
                ])
                ->action(function (SafetyIncident $record, array $data, SafetyService $service): void {
                    $service->followUp($record, $data, auth()->user());
                    Notification::make()->title('Tindak lanjut disimpan')->success()->send();
                }),
            Action::make('close')->label('Selesai')->icon(Heroicon::OutlinedShieldCheck)->color('success')
                ->visible(fn (SafetyIncident $record): bool => $officer() && $record->status !== IncidentStatus::Closed)
                ->requiresConfirmation()
                ->modalDescription('Pelapor mendapat pemberitahuan bahwa laporannya sudah ditindaklanjuti.')
                ->action(function (SafetyIncident $record, SafetyService $service): void {
                    $service->close($record, auth()->user());
                    Notification::make()->title('Laporan K3 selesai')->success()->send();
                }),
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => ListSafetyIncidents::route('/'),
            'view' => ViewSafetyIncident::route('/{record}'),
        ];
    }
}
