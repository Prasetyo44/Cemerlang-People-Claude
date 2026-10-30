<?php

namespace App\Filament\Resources\SecurityAttendances;

use App\Filament\Resources\SecurityAttendances\Pages\ManageSecurityAttendances;
use App\Models\SecurityAttendance;
use App\Models\SecurityGuard;
use App\Services\SecurityAttendanceService;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use UnitEnum;

/**
 * Riwayat jaga petugas security pihak ketiga, bahan pengecekan tagihan vendor.
 */
class SecurityAttendanceResource extends Resource
{
    protected static ?string $model = SecurityAttendance::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedClipboardDocumentCheck;

    protected static string|UnitEnum|null $navigationGroup = 'Absensi';

    protected static ?string $modelLabel = 'absensi security';

    protected static ?string $pluralModelLabel = 'Absensi Security';

    protected static ?string $slug = 'absensi-security';

    protected static ?int $navigationSort = 21;

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with('securityGuard'))
            ->defaultSort('check_in_at', 'desc')
            ->emptyStateHeading('Belum ada absensi security')
            ->columns([
                TextColumn::make('securityGuard.name')->label('Petugas')->searchable()->weight('medium')
                    ->description(fn (SecurityAttendance $record): string => $record->securityGuard->vendor_name),
                TextColumn::make('work_date')->label('Tanggal')->date('D, d M Y')->sortable(),
                TextColumn::make('check_in_at')->label('Masuk')->time('H:i')
                    ->description(fn (SecurityAttendance $record): string => $record->check_in_source->getLabel()),
                TextColumn::make('check_out_at')->label('Pulang')
                    ->formatStateUsing(fn (SecurityAttendance $record): string => $record->check_out_at->isSameDay($record->check_in_at) ? $record->check_out_at->format('H:i') : $record->check_out_at->translatedFormat('j M H:i'))
                    ->description(fn (SecurityAttendance $record): ?string => $record->check_out_source?->getLabel())
                    ->placeholder(fn (SecurityAttendance $record): string => $record->check_in_at->diffInHours(now()) >= SecurityAttendanceService::OPEN_SHIFT_HOURS ? 'Tidak absen pulang' : 'Masih jaga'),
                TextColumn::make('duration')->label('Lama jaga')->state(fn (SecurityAttendance $record): ?string => $record->durationLabel())->placeholder('-'),
                TextColumn::make('late_minutes')->label('Terlambat')
                    ->formatStateUsing(fn (int $state): string => $state > 0 ? $state.' menit' : '-')
                    ->color(fn (int $state): ?string => $state > 0 ? 'danger' : null),
                TextColumn::make('note')->label('Catatan')->placeholder('-')->limit(40)->toggleable(),
            ])
            ->filters([
                Filter::make('period')
                    ->schema([
                        DatePicker::make('from')->label('Dari tanggal')->default(now()->startOfMonth()),
                        DatePicker::make('until')->label('Sampai tanggal')->default(now()),
                    ])
                    ->query(fn (Builder $query, array $data): Builder => $query
                        ->when($data['from'] ?? null, fn (Builder $query, $date) => $query->whereDate('work_date', '>=', $date))
                        ->when($data['until'] ?? null, fn (Builder $query, $date) => $query->whereDate('work_date', '<=', $date))),
                SelectFilter::make('vendor')->label('Vendor')
                    ->options(fn (): array => SecurityGuard::query()->distinct()->orderBy('vendor_name')->pluck('vendor_name', 'vendor_name')->all())
                    ->query(fn (Builder $query, array $data): Builder => $query->when($data['value'] ?? null, fn (Builder $query, string $vendor) => $query->whereHas('securityGuard', fn (Builder $query) => $query->where('vendor_name', $vendor)))),
                SelectFilter::make('security_guard_id')->label('Petugas')->relationship('securityGuard', 'name')->searchable()->preload(),
            ])
            ->recordActions([
                self::manualAction('correct')->label('Koreksi')->icon(Heroicon::OutlinedPencilSquare)->color('gray'),
            ]);
    }

    /**
     * Catat baru (tanpa record) atau koreksi (dengan record) jam jaga oleh HRD.
     */
    public static function manualAction(string $name): Action
    {
        return Action::make($name)
            ->visible(fn (): bool => auth()->user()->isHrd())
            ->modalWidth('2xl')
            ->fillForm(fn (?SecurityAttendance $record): array => $record === null ? [] : [
                'security_guard_id' => $record->security_guard_id,
                'check_in_at' => $record->check_in_at->toDateTimeString(),
                'check_out_at' => $record->check_out_at?->toDateTimeString(),
                'note' => $record->note,
            ])
            ->schema([
                Select::make('security_guard_id')->label('Petugas')->required()->searchable()->preload()
                    ->options(fn (): array => SecurityGuard::query()->where('is_active', true)->orderBy('name')->get()->mapWithKeys(fn (SecurityGuard $guard): array => [$guard->id => "{$guard->name} ({$guard->vendor_name})"])->all())
                    ->disabled(fn (?SecurityAttendance $record): bool => $record !== null),
                DateTimePicker::make('check_in_at')->label('Jam masuk')->seconds(false)->required(),
                DateTimePicker::make('check_out_at')->label('Jam pulang')->seconds(false)->helperText('Kosongkan bila petugas masih jaga.'),
                TextInput::make('note')->label('Alasan dicatat manual')->required()->maxLength(500)->placeholder('Contoh: HP petugas mati, dikonfirmasi komandan regu'),
            ])
            ->action(function (array $data, ?SecurityAttendance $record, SecurityAttendanceService $service): void {
                $guard = $record?->securityGuard ?? SecurityGuard::query()->findOrFail($data['security_guard_id']);
                $service->recordManually($guard, $data, auth()->user(), $record);
                Notification::make()->title('Absensi petugas disimpan')->success()->send();
            });
    }

    public static function getPages(): array
    {
        return [
            'index' => ManageSecurityAttendances::route('/'),
        ];
    }
}
