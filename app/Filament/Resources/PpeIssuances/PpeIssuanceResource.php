<?php

namespace App\Filament\Resources\PpeIssuances;

use App\Filament\Resources\PpeIssuances\Pages\ListPpeIssuances;
use App\Models\Department;
use App\Models\Employee;
use App\Models\PpeIssuance;
use App\Services\SafetyService;
use BackedEnum;
use Carbon\CarbonImmutable;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use UnitEnum;

/**
 * APD (alat pelindung diri) yang diberikan ke karyawan dan kapan perlu diganti.
 */
class PpeIssuanceResource extends Resource
{
    protected static ?string $model = PpeIssuance::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedShieldCheck;

    protected static string|UnitEnum|null $navigationGroup = 'K3';

    protected static ?string $modelLabel = 'APD';

    protected static ?string $pluralModelLabel = 'APD Karyawan';

    protected static ?string $navigationLabel = 'APD Karyawan';

    protected static ?string $slug = 'apd-karyawan';

    protected static ?int $navigationSort = 20;

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with(['employee.department', 'issuer']))
            ->defaultSort('issued_on', 'desc')
            ->emptyStateHeading('Belum ada catatan APD')
            ->emptyStateDescription('Klik "Berikan APD" untuk mencatat helm, sepatu, sarung tangan, dll. yang diberikan ke karyawan.')
            ->columns([
                TextColumn::make('employee.name')->label('Karyawan')->weight('medium')->searchable()
                    ->description(fn (PpeIssuance $record): string => $record->employee->department?->name ?? '-'),
                TextColumn::make('item')->label('APD')->searchable()
                    ->description(fn (PpeIssuance $record): ?string => collect([$record->size ? 'Ukuran '.$record->size : null, $record->quantity > 1 ? $record->quantity.' buah' : null])->filter()->implode(' · ') ?: null),
                TextColumn::make('issued_on')->label('Diberikan')->date('j M Y')->sortable()
                    ->description(fn (PpeIssuance $record): ?string => $record->issuer?->name),
                TextColumn::make('replace_on')->label('Ganti')->date('j M Y')->sortable()->placeholder('Tidak dijadwalkan')
                    ->color(fn (PpeIssuance $record): ?string => match (true) {
                        $record->replaced_at !== null => 'gray',
                        $record->isDue() => 'danger',
                        $record->replace_on !== null && $record->replace_on->isBefore(today()->addDays(30)) => 'warning',
                        default => null,
                    })
                    ->description(fn (PpeIssuance $record): ?string => match (true) {
                        $record->replaced_at !== null => 'Sudah diganti',
                        $record->isDue() => 'Perlu diganti',
                        default => null,
                    }),
                TextColumn::make('notes')->label('Catatan')->placeholder('-')->limit(40)->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                Filter::make('due')->label('Perlu diganti (30 hari ke depan)')
                    ->query(fn (Builder $query) => $query->whereNull('replaced_at')->whereNotNull('replace_on')->whereDate('replace_on', '<=', today()->addDays(30))),
                TernaryFilter::make('active')->label('Masih dipakai')->default(true)
                    ->queries(true: fn (Builder $query) => $query->whereNull('replaced_at'), false: fn (Builder $query) => $query->whereNotNull('replaced_at')),
                SelectFilter::make('item')->label('Jenis APD')->options(fn (): array => array_combine(array_keys(SafetyService::ppeItems()), array_keys(SafetyService::ppeItems()))),
                SelectFilter::make('department')->label('Departemen')
                    ->options(fn (): array => Department::query()->orderBy('name')->pluck('name', 'id')->all())
                    ->query(fn (Builder $query, array $data) => filled($data['value'] ?? null) ? $query->whereHas('employee', fn (Builder $employee) => $employee->where('department_id', $data['value'])) : $query),
            ])
            ->recordActions([
                DeleteAction::make()->label('Hapus'),
            ]);
    }

    public static function issueAction(): Action
    {
        return Action::make('issue')
            ->label('Berikan APD')
            ->icon(Heroicon::OutlinedShieldCheck)
            ->visible(fn (): bool => SafetyService::isOfficer(auth()->user()))
            ->modalDescription('Bisa untuk beberapa karyawan sekaligus. APD jenis yang sama yang sebelumnya dipakai otomatis ditandai sudah diganti.')
            ->schema([
                Select::make('employee_ids')->label('Karyawan')->multiple()->searchable()
                    ->options(fn (): array => Employee::query()->where('is_active', true)->with('department')->orderBy('name')->get()
                        ->mapWithKeys(fn (Employee $employee): array => [$employee->id => $employee->name.' ('.($employee->department?->name ?? '-').')'])->all()),
                Select::make('department_ids')->label('Atau semua karyawan di departemen')->multiple()->searchable()
                    ->options(fn (): array => Department::query()->orderBy('name')->pluck('name', 'id')->all()),
                Select::make('item')->label('Jenis APD')->required()->live()
                    ->options(fn (): array => array_combine(array_keys(SafetyService::ppeItems()), array_keys(SafetyService::ppeItems())))
                    ->afterStateUpdated(fn (Set $set, ?string $state) => $set('replace_months', SafetyService::ppeItems()[$state] ?? null))
                    ->helperText('Daftar APD diatur Tim IT di Pengaturan Umum.'),
                TextInput::make('size')->label('Ukuran')->maxLength(20)->placeholder('Contoh: 42, L, XL'),
                TextInput::make('quantity')->label('Jumlah per orang')->numeric()->integer()->minValue(1)->maxValue(100)->default(1)->required(),
                DatePicker::make('issued_on')->label('Tanggal diberikan')->native(false)->default(today())->maxDate(today())->required(),
                TextInput::make('replace_months')->label('Ganti setiap')->numeric()->integer()->minValue(0)->maxValue(120)->suffix('bulan')
                    ->helperText(fn (Get $get): string => 'Kosong/0 = tidak dijadwalkan.'),
                TextInput::make('notes')->label('Catatan')->maxLength(255),
            ])
            ->action(function (array $data, SafetyService $service): void {
                $ids = Employee::query()->where('is_active', true)
                    ->where(fn (Builder $query) => $query->whereKey($data['employee_ids'] ?? [])->orWhereIn('department_id', $data['department_ids'] ?? []))
                    ->pluck('id')->all();
                $count = $service->issuePpe(
                    $ids,
                    $data['item'],
                    $data['size'] ?? null,
                    (int) $data['quantity'],
                    CarbonImmutable::parse($data['issued_on']),
                    filled($data['replace_months'] ?? null) ? (int) $data['replace_months'] : 0,
                    $data['notes'] ?? null,
                    auth()->user(),
                );
                Notification::make()->title('APD dicatat untuk '.$count.' karyawan')->success()->send();
            });
    }

    public static function getPages(): array
    {
        return [
            'index' => ListPpeIssuances::route('/'),
        ];
    }
}
