<?php

namespace App\Filament\Actions;

use App\Enums\PayFrequency;
use App\Enums\PayrollAdjustmentKind;
use App\Enums\PayrollStatus;
use App\Filament\Resources\PayrollRuns\PayrollRunResource;
use App\Models\PayrollLine;
use App\Models\PayrollRun;
use App\Models\User;
use App\Services\PayrollAdjustmentService;
use App\Services\PayrollExport;
use App\Services\PayrollService;
use App\Services\PeriodLockService;
use Carbon\CarbonImmutable;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Radio;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Support\Icons\Heroicon;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * Tombol penggajian di panel: buat periode, hitung ulang, ubah slip, konfirmasi Direksi, catat bayar Finance, unduh Excel BCA.
 */
class PayrollActions
{
    public static function create(): Action
    {
        return Action::make('createPayroll')
            ->label('Buat penggajian')
            ->icon(Heroicon::OutlinedPlus)
            ->visible(fn (): bool => self::user()->hasRole(User::ROLE_DIRECTOR))
            ->schema([
                Radio::make('frequency')->label('Jenis')->options(PayFrequency::class)->default(PayFrequency::Monthly->value)->required()->live()
                    ->afterStateUpdated(fn (Set $set, PayFrequency|string|null $state) => $set('period_start', self::isWeekly($state)
                        ? CarbonImmutable::today()->previous(CarbonImmutable::FRIDAY)->toDateString()
                        : CarbonImmutable::today()->startOfMonth()->toDateString())),
                DatePicker::make('period_start')->label('Awal periode')->default(CarbonImmutable::today()->startOfMonth()->toDateString())->required()
                    ->helperText(fn (Get $get): string => self::isWeekly($get('frequency')) ? 'Pilih hari Jumat. Periode otomatis sampai Kamis berikutnya.' : 'Biasanya tanggal 1.'),
                DatePicker::make('period_end')->label('Akhir periode')->default(CarbonImmutable::today()->endOfMonth()->toDateString())
                    ->visible(fn (Get $get): bool => ! self::isWeekly($get('frequency')))
                    ->required(fn (Get $get): bool => ! self::isWeekly($get('frequency'))),
                DatePicker::make('pay_date')->label('Tanggal bayar')->default(CarbonImmutable::today()->endOfMonth()->toDateString())->required(),
            ])
            ->action(function (array $data, Action $action): void {
                $run = app(PayrollService::class)->create(
                    self::isWeekly($data['frequency']) ? PayFrequency::Weekly : PayFrequency::Monthly,
                    CarbonImmutable::parse($data['period_start']),
                    CarbonImmutable::parse($data['period_end'] ?? $data['period_start']),
                    CarbonImmutable::parse($data['pay_date']),
                    self::user(),
                );

                Notification::make()->title("Penggajian {$run->code} dibuat dengan {$run->lines()->count()} slip.")->success()->send();
                $action->redirect(PayrollRunResource::getUrl('view', ['record' => $run]));
            });
    }

    public static function regenerate(): Action
    {
        return Action::make('regenerate')
            ->label('Hitung ulang')
            ->icon(Heroicon::OutlinedArrowPath)
            ->color('gray')
            ->visible(fn (PayrollRun $record): bool => $record->isDraft() && self::user()->hasRole(User::ROLE_DIRECTOR))
            ->requiresConfirmation()
            ->modalDescription('Mengambil ulang data gaji, absensi, dan lembur terbaru. Tunjangan lain, potongan, koperasi, dan PPh 21 manual yang sudah Anda isi tetap dipakai.')
            ->action(function (PayrollRun $record): void {
                $result = app(PayrollService::class)->generate($record, self::user());
                $notification = Notification::make()->title("{$result['lines']} slip dihitung ulang.")->success();

                if ($result['missing_profiles'] !== []) {
                    $notification->body(count($result['missing_profiles']).' karyawan belum punya data gaji: '.implode(', ', array_slice($result['missing_profiles'], 0, 10)).(count($result['missing_profiles']) > 10 ? ', …' : ''))
                        ->warning()->persistent();
                }

                $notification->send();
            });
    }

    public static function editLine(): Action
    {
        return Action::make('editLine')
            ->label('Ubah')
            ->icon(Heroicon::OutlinedPencilSquare)
            ->visible(fn (PayrollLine $record): bool => $record->payrollRun->isDraft()
                && self::user()->hasRole(User::ROLE_DIRECTOR)
                && $record->employee_id !== self::user()->employee?->id)
            ->modalHeading(fn (PayrollLine $record): string => "Slip {$record->employee_name}")
            ->fillForm(fn (PayrollLine $record): array => $record->only(['base_pay', 'extra_allowance', 'extra_allowance_note', 'deduction', 'deduction_note', 'cooperative_deduction', 'pph21_override']))
            ->schema([
                TextInput::make('base_pay')->label('Gaji pokok / upah periode ini')->numeric()->minValue(0)->prefix('Rp')->required(),
                TextInput::make('extra_allowance')->label('Tunjangan lain')->numeric()->minValue(0)->prefix('Rp')->required(),
                TextInput::make('extra_allowance_note')->label('Keterangan tunjangan lain')->maxLength(255),
                TextInput::make('deduction')->label('Potongan')->numeric()->minValue(0)->prefix('Rp')->required(),
                TextInput::make('deduction_note')->label('Keterangan potongan')->maxLength(255),
                TextInput::make('cooperative_deduction')->label('Potongan koperasi')->numeric()->minValue(0)->prefix('Rp')->required(),
                TextInput::make('pph21_override')->label('PPh 21 manual')->numeric()->minValue(0)->prefix('Rp')
                    ->helperText('Kosongkan agar PPh 21 dihitung sistem.'),
            ])
            ->action(function (PayrollLine $record, array $data): void {
                $data['pph21_override'] = filled($data['pph21_override'] ?? null) ? (int) $data['pph21_override'] : null;

                foreach (['base_pay', 'extra_allowance', 'deduction', 'cooperative_deduction'] as $key) {
                    $data[$key] = (int) $data[$key];
                }

                app(PayrollService::class)->updateLine($record, $data, self::user());
                Notification::make()->title('Slip disimpan dan dihitung ulang.')->success()->send();
            });
    }

    /**
     * Koreksi slip yang sudah dikonfirmasi; selisihnya masuk ke slip periode berikutnya.
     */
    public static function adjustLine(): Action
    {
        return Action::make('adjustLine')
            ->label('Koreksi')
            ->icon(Heroicon::OutlinedArrowPathRoundedSquare)
            ->color('gray')
            ->visible(fn (PayrollLine $record): bool => ! $record->payrollRun->isDraft()
                && self::user()->hasRole(User::ROLE_DIRECTOR)
                && $record->employee_id !== self::user()->employee?->id)
            ->modalHeading(fn (PayrollLine $record): string => "Koreksi gaji {$record->employee_name}")
            ->modalDescription('Slip ini tidak diubah. Selisihnya otomatis masuk ke slip periode berikutnya.')
            ->schema(self::adjustmentFields())
            ->action(function (PayrollLine $record, array $data): void {
                app(PayrollAdjustmentService::class)->create($record->employee, $record, $data['kind'] instanceof PayrollAdjustmentKind ? $data['kind'] : PayrollAdjustmentKind::from($data['kind']), (int) $data['amount'], $data['reason'], self::user());
                Notification::make()->title('Koreksi dicatat, akan masuk slip berikutnya.')->success()->send();
            });
    }

    /**
     * @return array<int, Radio|TextInput|Textarea>
     */
    public static function adjustmentFields(): array
    {
        return [
            Radio::make('kind')->label('Jenis')->options(PayrollAdjustmentKind::class)->default(PayrollAdjustmentKind::Underpaid->value)->required(),
            TextInput::make('amount')->label('Nominal')->numeric()->minValue(1)->maxValue(PayrollAdjustmentService::MAX_AMOUNT)->prefix('Rp')->required(),
            Textarea::make('reason')->label('Alasan')->required()->minLength(10)->maxLength(1000)
                ->placeholder('Contoh: lembur 12 Okt belum terhitung, berita acara BA/HRD/2026/031'),
        ];
    }

    public static function finalize(): Action
    {
        return Action::make('finalize')
            ->label('Konfirmasi gaji')
            ->icon(Heroicon::OutlinedCheckBadge)
            ->color('success')
            ->visible(fn (PayrollRun $record): bool => $record->isDraft() && self::user()->hasRole(User::ROLE_DIRECTOR))
            ->requiresConfirmation()
            ->modalDescription(function (PayrollRun $record): string {
                $text = 'Setelah dikonfirmasi, angka slip terkunci, karyawan bisa melihat slipnya, dan Finance bisa mengunduh file transfer BCA.';
                $periodLocks = app(PeriodLockService::class);
                $openMonth = collect([$record->period_start, $record->period_end])->first(fn ($date): bool => ! $periodLocks->isClosed($date));

                return $openMonth === null ? $text : $text.' Perhatian: periode absensi '.$openMonth->translatedFormat('F Y').' belum ditutup HRD, jadi absensi masih bisa berubah setelah gaji dikonfirmasi.';
            })
            ->action(function (PayrollRun $record): void {
                app(PayrollService::class)->finalize($record, self::user());
                Notification::make()->title('Penggajian dikonfirmasi.')->success()->send();
            });
    }

    public static function reopen(): Action
    {
        return Action::make('reopen')
            ->label('Buka kembali')
            ->icon(Heroicon::OutlinedLockOpen)
            ->color('gray')
            ->visible(fn (PayrollRun $record): bool => $record->status === PayrollStatus::Final && self::user()->hasRole(User::ROLE_DIRECTOR))
            ->requiresConfirmation()
            ->modalDescription('Slip kembali menjadi draft dan tersembunyi dari karyawan sampai dikonfirmasi lagi.')
            ->action(function (PayrollRun $record): void {
                app(PayrollService::class)->reopen($record, self::user());
                Notification::make()->title('Penggajian dibuka kembali.')->success()->send();
            });
    }

    public static function markPaid(): Action
    {
        return Action::make('markPaid')
            ->label('Catat sudah dibayar')
            ->icon(Heroicon::OutlinedBanknotes)
            ->color('success')
            ->visible(fn (PayrollRun $record): bool => $record->status === PayrollStatus::Final && self::user()->hasRole(User::ROLE_FINANCE))
            ->schema([
                DatePicker::make('paid_on')->label('Tanggal transfer')->default(CarbonImmutable::today()->toDateString())->maxDate(today())->required(),
                TextInput::make('reference')->label('Nomor referensi KlikBCA Bisnis')->required()->maxLength(255),
            ])
            ->action(function (PayrollRun $record, array $data): void {
                app(PayrollService::class)->markPaid($record, self::user(), CarbonImmutable::parse($data['paid_on']), $data['reference']);
                Notification::make()->title('Pembayaran gaji dicatat.')->success()->send();
            });
    }

    public static function download(): Action
    {
        return Action::make('download')
            ->label('Unduh Excel BCA')
            ->icon(Heroicon::OutlinedArrowDownTray)
            ->color('gray')
            ->visible(fn (PayrollRun $record): bool => self::user()->hasAnyRole([User::ROLE_DIRECTOR, User::ROLE_FINANCE])
                && ($record->status !== PayrollStatus::Draft || self::user()->hasRole(User::ROLE_DIRECTOR)))
            ->action(function (PayrollRun $record): BinaryFileResponse {
                $export = app(PayrollExport::class);

                return response()->download($export->write($record), $export->fileName($record), [
                    'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
                ])->deleteFileAfterSend();
            });
    }

    private static function isWeekly(PayFrequency|string|null $frequency): bool
    {
        return $frequency === PayFrequency::Weekly || $frequency === PayFrequency::Weekly->value;
    }

    private static function user(): User
    {
        /** @var User */
        return auth()->user();
    }
}
