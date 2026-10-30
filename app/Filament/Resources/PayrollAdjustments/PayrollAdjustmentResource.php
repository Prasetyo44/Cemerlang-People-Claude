<?php

namespace App\Filament\Resources\PayrollAdjustments;

use App\Enums\PayrollAdjustmentKind;
use App\Filament\Actions\PayrollActions;
use App\Filament\Resources\PayrollAdjustments\Pages\ManagePayrollAdjustments;
use App\Models\Employee;
use App\Models\PayrollAdjustment;
use App\Models\User;
use App\Services\PayrollAdjustmentService;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use UnitEnum;

/**
 * Daftar gaji susulan dan kelebihan bayar beserta slip tempat selisihnya dibayarkan/dipotong.
 */
class PayrollAdjustmentResource extends Resource
{
    protected static ?string $model = PayrollAdjustment::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedArrowPathRoundedSquare;

    protected static string|UnitEnum|null $navigationGroup = 'Payroll';

    protected static ?string $modelLabel = 'koreksi gaji';

    protected static ?string $pluralModelLabel = 'Gaji Susulan & Koreksi';

    protected static ?string $slug = 'koreksi-gaji';

    protected static ?int $navigationSort = 12;

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with(['employee', 'sourceLine.payrollRun', 'payrollLine.payrollRun', 'createdBy']))
            ->defaultSort('created_at', 'desc')
            ->emptyStateHeading('Belum ada gaji susulan atau koreksi')
            ->emptyStateDescription('Buat dari tombol Koreksi di slip yang sudah dikonfirmasi, atau dari tombol di atas.')
            ->columns([
                TextColumn::make('employee.name')->label('Karyawan')->searchable()->weight('medium')
                    ->description(fn (PayrollAdjustment $record): string => $record->employee->nik),
                TextColumn::make('kind')->label('Jenis')->badge(),
                TextColumn::make('amount')->label('Nominal')->money('IDR', locale: 'id', decimalPlaces: 0),
                TextColumn::make('reason')->label('Alasan')->wrap()->limit(80)
                    ->description(fn (PayrollAdjustment $record): ?string => $record->sourceLine ? 'Koreksi slip '.$record->sourceLine->payrollRun->code : null),
                TextColumn::make('status')->label('Status')->badge()
                    ->state(fn (PayrollAdjustment $record): string => $record->statusLabel())
                    ->color(fn (PayrollAdjustment $record): string => $record->statusColor()),
                TextColumn::make('createdBy.name')->label('Dibuat')->placeholder('-')
                    ->description(fn (PayrollAdjustment $record): string => $record->created_at->translatedFormat('j M Y')),
            ])
            ->filters([
                TernaryFilter::make('pending')->label('Belum masuk slip')
                    ->queries(
                        true: fn (Builder $query) => $query->whereNull('payroll_line_id')->whereNull('cancelled_at'),
                        false: fn (Builder $query) => $query->where(fn (Builder $query) => $query->whereNotNull('payroll_line_id')->orWhereNotNull('cancelled_at')),
                    ),
            ])
            ->recordActions([
                Action::make('cancel')->label('Batalkan')->icon(Heroicon::OutlinedXMark)->color('danger')
                    ->visible(fn (PayrollAdjustment $record): bool => $record->cancelled_at === null && ! $record->isSettled() && auth()->user()->hasRole(User::ROLE_DIRECTOR))
                    ->requiresConfirmation()
                    ->modalDescription('Koreksi dibatalkan dan dikeluarkan dari slip draft bila sudah masuk.')
                    ->action(function (PayrollAdjustment $record, PayrollAdjustmentService $service): void {
                        $service->cancel($record, auth()->user());
                        Notification::make()->title('Koreksi dibatalkan')->success()->send();
                    }),
            ]);
    }

    /**
     * Gaji susulan tanpa slip asal, misalnya karyawan yang terlewat dari penggajian bulan lalu.
     */
    public static function createAction(): Action
    {
        return Action::make('create')
            ->label('Buat gaji susulan / koreksi')
            ->icon(Heroicon::OutlinedPlus)
            ->visible(fn (): bool => auth()->user()->hasRole(User::ROLE_DIRECTOR))
            ->modalDescription('Selisih akan dimuat otomatis di slip gaji draft berikutnya milik karyawan ini.')
            ->schema([
                Select::make('employee_id')->label('Karyawan')->required()->searchable()
                    ->options(fn (): array => Employee::query()->where('is_active', true)->whereKeyNot(auth()->user()->employee?->id ?? 0)
                        ->orderBy('name')->get()->mapWithKeys(fn (Employee $employee): array => [$employee->id => "{$employee->name} ({$employee->nik})"])->all()),
                ...PayrollActions::adjustmentFields(),
            ])
            ->action(function (array $data, PayrollAdjustmentService $service): void {
                $service->create(Employee::query()->findOrFail($data['employee_id']), null, $data['kind'] instanceof PayrollAdjustmentKind ? $data['kind'] : PayrollAdjustmentKind::from($data['kind']), (int) $data['amount'], $data['reason'], auth()->user());
                Notification::make()->title('Koreksi dicatat, akan masuk slip berikutnya.')->success()->send();
            });
    }

    public static function getPages(): array
    {
        return [
            'index' => ManagePayrollAdjustments::route('/'),
        ];
    }
}
