<?php

namespace App\Filament\Resources\EmployeeLoans;

use App\Enums\EmployeeLoanStatus;
use App\Enums\PayrollStatus;
use App\Filament\Resources\EmployeeLoans\Pages\ManageEmployeeLoans;
use App\Models\Employee;
use App\Models\EmployeeLoan;
use App\Models\User;
use App\Policies\EmployeeLoanPolicy;
use App\Services\EmployeeLoanService;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use UnitEnum;

/**
 * Kasbon karyawan yang dicicil otomatis dari slip gaji.
 */
class EmployeeLoanResource extends Resource
{
    protected static ?string $model = EmployeeLoan::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedBanknotes;

    protected static string|UnitEnum|null $navigationGroup = 'Payroll';

    protected static ?string $modelLabel = 'kasbon';

    protected static ?string $pluralModelLabel = 'Kasbon';

    protected static ?string $slug = 'kasbon';

    protected static ?int $navigationSort = 6;

    public static function getEloquentQuery(): Builder
    {
        /** @var User|null $user */
        $user = auth()->user();
        $query = parent::getEloquentQuery()->with(['employee', 'decidedBy'])->withSum([
            'payments as paid_sum' => fn (Builder $query) => $query->whereHas('payrollLine.payrollRun', fn (Builder $query) => $query->where('status', '!=', PayrollStatus::Draft)),
        ], 'amount');

        if ($user !== null && EmployeeLoanPolicy::seesAll($user)) {
            return $query;
        }

        return $query->where('employee_id', $user?->employee?->id ?? 0);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('created_at', 'desc')
            ->emptyStateHeading('Belum ada kasbon')
            ->emptyStateDescription('Ajukan kasbon dari tombol di atas. Setelah disetujui Direksi, cicilannya dipotong otomatis dari gaji.')
            ->columns([
                TextColumn::make('code')->label('Nomor')->searchable()->weight('medium')
                    ->description(fn (EmployeeLoan $record): string => $record->created_at->translatedFormat('j M Y')),
                TextColumn::make('employee.name')->label('Karyawan')->searchable()
                    ->description(fn (EmployeeLoan $record): string => str($record->reason)->limit(40)),
                TextColumn::make('amount')->label('Pinjaman')->money('IDR', locale: 'id', decimalPlaces: 0)
                    ->description(fn (EmployeeLoan $record): string => "{$record->installments}x ".EmployeeLoanService::rupiah($record->installment_amount)),
                TextColumn::make('remaining')->label('Sisa')
                    ->state(fn (EmployeeLoan $record): int => max(0, $record->amount - (int) $record->paid_sum))
                    ->money('IDR', locale: 'id', decimalPlaces: 0)
                    ->tooltip(fn (EmployeeLoan $record): string => 'Sudah dipotong '.EmployeeLoanService::rupiah((int) $record->paid_sum)),
                TextColumn::make('status')->label('Status')->badge()
                    ->description(fn (EmployeeLoan $record): ?string => $record->decision_note ?? $record->decidedBy?->name)
                    ->tooltip(fn (EmployeeLoan $record): ?string => $record->decidedBy ? 'Diputuskan '.$record->decidedBy->name : null),
            ])
            ->filters([
                SelectFilter::make('status')->label('Status')->options(EmployeeLoanStatus::class),
            ])
            ->recordActions([
                Action::make('approve')->label('Setujui')->icon(Heroicon::OutlinedCheck)->color('success')
                    ->visible(fn (EmployeeLoan $record): bool => self::canDecide($record))
                    ->modalHeading(fn (EmployeeLoan $record): string => "Setujui kasbon {$record->employee->name}?")
                    ->modalDescription(fn (EmployeeLoan $record): string => EmployeeLoanService::rupiah($record->amount)." dipotong {$record->installments}x dari gaji mulai slip draft berikutnya.")
                    ->schema([Textarea::make('note')->label('Catatan (boleh kosong)')->maxLength(1000)])
                    ->action(function (EmployeeLoan $record, array $data, EmployeeLoanService $service): void {
                        $service->approve($record, auth()->user(), $data['note'] ?? null);
                        Notification::make()->title('Kasbon disetujui')->success()->send();
                    }),
                ActionGroup::make([
                    Action::make('reject')->label('Tolak')->icon(Heroicon::OutlinedXMark)->color('danger')
                        ->visible(fn (EmployeeLoan $record): bool => self::canDecide($record))
                        ->schema([Textarea::make('reason')->label('Alasan penolakan')->required()->minLength(5)->maxLength(1000)])
                        ->action(function (EmployeeLoan $record, array $data, EmployeeLoanService $service): void {
                            $service->reject($record, auth()->user(), $data['reason']);
                            Notification::make()->title('Kasbon ditolak')->success()->send();
                        }),
                    Action::make('cancel')->label('Batalkan')->icon(Heroicon::OutlinedTrash)->color('gray')
                        ->visible(fn (EmployeeLoan $record): bool => self::canCancel($record))
                        ->requiresConfirmation()
                        ->modalDescription('Kasbon dibatalkan dan potongannya dikeluarkan dari slip draft.')
                        ->action(function (EmployeeLoan $record, EmployeeLoanService $service): void {
                            $service->cancel($record, auth()->user());
                            Notification::make()->title('Kasbon dibatalkan')->success()->send();
                        }),
                ]),
            ]);
    }

    public static function submitAction(): Action
    {
        return Action::make('submit')
            ->label('Ajukan kasbon')
            ->icon(Heroicon::OutlinedPlus)
            ->modalDescription('Setelah disetujui Direksi, cicilan dipotong otomatis di setiap slip gaji sampai lunas.')
            ->schema([
                Select::make('employee_id')->label('Karyawan')->searchable()
                    ->visible(fn (): bool => auth()->user()->isHrd())
                    ->required(fn (): bool => auth()->user()->isHrd())
                    ->options(fn (): array => Employee::query()->where('is_active', true)->orderBy('name')->get()
                        ->mapWithKeys(fn (Employee $employee): array => [$employee->id => "{$employee->name} ({$employee->nik})"])->all()),
                TextInput::make('amount')->label('Nominal pinjaman')->numeric()->prefix('Rp')->required()->live(onBlur: true)
                    ->minValue(EmployeeLoanService::MIN_AMOUNT)->maxValue(EmployeeLoanService::MAX_AMOUNT),
                TextInput::make('installments')->label('Dicicil berapa kali gajian')->numeric()->integer()->required()->default(3)->live(onBlur: true)
                    ->minValue(1)->maxValue(EmployeeLoanService::MAX_INSTALLMENTS)
                    ->helperText(fn (Get $get): string => (int) $get('amount') > 0 && (int) $get('installments') > 0
                        ? 'Potongan per gajian: '.EmployeeLoanService::rupiah(EmployeeLoanService::installmentFor((int) $get('amount'), (int) $get('installments')))
                        : 'Isi nominal untuk melihat potongan per gajian.'),
                Textarea::make('reason')->label('Keperluan')->required()->minLength(5)->maxLength(1000)
                    ->placeholder('Contoh: biaya sekolah anak, perbaikan motor'),
            ])
            ->action(function (array $data, EmployeeLoanService $service): void {
                /** @var User $user */
                $user = auth()->user();
                $employee = $user->isHrd() && filled($data['employee_id'] ?? null)
                    ? Employee::query()->findOrFail($data['employee_id'])
                    : $user->employee;

                if ($employee === null) {
                    Notification::make()->title('Akun Anda belum terhubung ke data karyawan.')->danger()->send();

                    return;
                }

                $service->submit($employee, (int) $data['amount'], (int) $data['installments'], $data['reason'], $user);
                Notification::make()->title('Kasbon diajukan, menunggu persetujuan Direksi.')->success()->send();
            });
    }

    private static function canDecide(EmployeeLoan $loan): bool
    {
        /** @var User $user */
        $user = auth()->user();

        return $loan->status === EmployeeLoanStatus::Pending && $user->hasRole(User::ROLE_DIRECTOR) && $loan->employee_id !== $user->employee?->id;
    }

    private static function canCancel(EmployeeLoan $loan): bool
    {
        /** @var User $user */
        $user = auth()->user();

        return match ($loan->status) {
            EmployeeLoanStatus::Pending => $user->hasRole(User::ROLE_DIRECTOR) || $loan->employee_id === $user->employee?->id || $loan->requested_by_user_id === $user->id,
            EmployeeLoanStatus::Active => $user->hasRole(User::ROLE_DIRECTOR) && (int) $loan->paid_sum === 0,
            default => false,
        };
    }

    public static function getPages(): array
    {
        return [
            'index' => ManageEmployeeLoans::route('/'),
        ];
    }
}
