<?php

namespace App\Filament\Pages;

use App\Enums\PayFrequency;
use App\Filament\Resources\PayrollRuns\PayrollRunResource;
use App\Models\EmployeeRequest;
use App\Models\PayrollRun;
use App\Models\User;
use App\Services\DailyWorkerPay;
use App\Services\MenuAccess;
use App\Services\PayrollService;
use App\Services\XlsxWriter;
use BackedEnum;
use Carbon\CarbonImmutable;
use Closure;
use Filament\Actions\Action;
use Filament\Forms\Components\Radio;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Collection;
use Livewire\Attributes\Url;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use UnitEnum;

/**
 * Rekap mingguan karyawan Harian Lepas (HL): per tanggal masuk/sakit/izin, hari yang dibayar, dan total upah.
 * HRD memakai halaman ini tiap hari lapor (bawaan Kamis pagi) untuk melapor ke Finance; Direksi dan Finance ikut melihat.
 */
class DailyWorkerRecap extends Page
{
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedCalendarDays;

    protected static string|UnitEnum|null $navigationGroup = 'Payroll';

    protected static ?string $slug = 'rekap-harian-lepas';

    protected static ?string $navigationLabel = 'Rekap Harian Lepas';

    protected static ?string $title = 'Rekap Upah Harian Lepas (HL)';

    protected static ?int $navigationSort = 12;

    protected string $view = 'filament.pages.daily-worker-recap';

    #[Url]
    public ?string $week = null;

    public static function canAccess(): bool
    {
        /** @var User|null $user */
        $user = auth()->user();

        return $user !== null
            && ($user->handlesDailyWorkerPay() || $user->hasAnyRole([User::ROLE_DIRECTOR, User::ROLE_FINANCE]))
            && MenuAccess::allows($user, 'daily_workers');
    }

    public function mount(): void
    {
        $days = app(DailyWorkerPay::class);
        $this->week = $days->periodStartFor(CarbonImmutable::parse($this->week ?? $days->lastClosedPeriodStart()->toDateString()))->toDateString();
    }

    public function getSubheading(): string
    {
        $days = app(DailyWorkerPay::class);

        return "Periode {$days->startWeekdayName()}–{$days->endWeekdayName()}. HRD melapor ke Finance tiap {$days->startWeekdayName()} pagi, transfer hari {$days->payWeekdayName()}."
            .' Sakit dengan surat dokter dibayar; cuti/izin (duka, menikah, dll) dibayar bila diputuskan HRD.';
    }

    public function start(): CarbonImmutable
    {
        return CarbonImmutable::parse($this->week);
    }

    public function end(): CarbonImmutable
    {
        return app(DailyWorkerPay::class)->periodEnd($this->start());
    }

    /**
     * @return Collection<int, array<string, mixed>>
     */
    public function getRows(): Collection
    {
        return app(DailyWorkerPay::class)->week($this->start());
    }

    /**
     * @return Collection<int, EmployeeRequest>
     */
    public function getPendingDecisions(): Collection
    {
        return app(DailyWorkerPay::class)->pendingDecisions($this->start(), $this->end());
    }

    public function getRun(): ?PayrollRun
    {
        return PayrollRun::query()->where('frequency', PayFrequency::Weekly)->whereDate('period_start', $this->start())->first();
    }

    public function noteFor(array $row): string
    {
        return app(DailyWorkerPay::class)->note($row['summary']);
    }

    public function canDecide(): bool
    {
        return self::user()->handlesDailyWorkerPay();
    }

    protected function getHeaderActions(): array
    {
        $days = app(DailyWorkerPay::class);

        return [
            Action::make('week')
                ->label(fn (): string => $this->start()->translatedFormat('j M').' – '.$this->end()->translatedFormat('j M Y'))
                ->icon(Heroicon::OutlinedCalendar)
                ->color('gray')
                ->fillForm(fn (): array => ['week' => $this->week])
                ->schema([
                    Select::make('week')->label('Periode')->required()
                        ->options(fn (): array => collect(range(-1, 11))->mapWithKeys(function (int $back) use ($days): array {
                            $start = $days->lastClosedPeriodStart()->subWeeks($back);

                            return [$start->toDateString() => $start->translatedFormat('j M').' – '.$days->periodEnd($start)->translatedFormat('j M Y').($back === -1 ? ' (berjalan)' : '')];
                        })->all()),
                ])
                ->action(fn (array $data) => $this->week = $data['week']),
            Action::make('download')
                ->label('Unduh Excel')
                ->icon(Heroicon::OutlinedArrowDownTray)
                ->color('gray')
                ->action(function (DailyWorkerPay $days, XlsxWriter $writer): BinaryFileResponse {
                    return response()->download($writer->write(['Rekap HL' => $days->excelRows($this->start())]), 'rekap-harian-lepas-'.$this->start()->format('Ymd').'.xlsx', [
                        'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
                    ])->deleteFileAfterSend();
                }),
            Action::make('openRun')
                ->label('Buka penggajian minggu ini')
                ->icon(Heroicon::OutlinedBanknotes)
                ->visible(fn (): bool => $this->getRun() !== null)
                ->url(fn (): string => PayrollRunResource::getUrl('view', ['record' => $this->getRun()])),
            Action::make('createRun')
                ->label('Buat upah & laporkan')
                ->icon(Heroicon::OutlinedPaperAirplane)
                ->visible(fn (): bool => $this->getRun() === null
                    && PayrollService::canManage(self::user(), PayFrequency::Weekly)
                    && $this->end()->lessThan(CarbonImmutable::today()))
                ->requiresConfirmation()
                ->modalDescription(fn (): string => 'Membuat slip upah untuk periode ini dengan tanggal transfer '.$days->payDateFor($this->end())->translatedFormat('l, j F Y').'. Periksa slipnya, lalu tekan "Laporkan ke Finance".')
                ->action(function (Action $action) use ($days): void {
                    $run = app(PayrollService::class)->create(PayFrequency::Weekly, $this->start(), $this->end(), $days->payDateFor($this->end()), self::user());
                    Notification::make()->title("Upah {$run->code} dibuat untuk {$run->lines()->count()} orang.")->success()->send();
                    $action->redirect(PayrollRunResource::getUrl('view', ['record' => $run]));
                }),
        ];
    }

    /**
     * Tombol keputusan HRD per pengajuan cuti/izin HL di daftar "Menunggu keputusan".
     */
    public function decideAction(): Action
    {
        return self::decision(fn (array $arguments): EmployeeRequest => EmployeeRequest::query()->findOrFail($arguments['request']))
            ->name('decide');
    }

    /**
     * @param  Closure(array<string, mixed>): EmployeeRequest  $resolve
     */
    public static function decision(Closure $resolve): Action
    {
        return Action::make('decideDailyWorkerPay')
            ->label('Putuskan bayar HL')
            ->icon(Heroicon::OutlinedScale)
            ->color('warning')
            ->size('sm')
            ->modalHeading(fn (array $arguments, ?EmployeeRequest $record = null): string => 'Upah Harian Lepas: '.($record ?? $resolve($arguments))->employee->name)
            ->modalDescription(fn (array $arguments, ?EmployeeRequest $record = null): string => ($record ?? $resolve($arguments))->approvalSummary())
            ->fillForm(fn (array $arguments, ?EmployeeRequest $record = null): array => [
                'paid' => ($record ?? $resolve($arguments))->daily_worker_paid === null ? null : (($record ?? $resolve($arguments))->daily_worker_paid ? '1' : '0'),
                'note' => ($record ?? $resolve($arguments))->daily_worker_pay_note,
            ])
            ->schema([
                Radio::make('paid')->label('Hari-hari ini dihitung masuk dan dibayar?')->required()
                    ->options(['1' => 'Ya, dibayar', '0' => 'Tidak dibayar']),
                TextInput::make('note')->label('Catatan HRD')->maxLength(255)->placeholder('Contoh: duka ayah kandung, dibayar 2 hari sesuai kebijakan'),
            ])
            ->action(function (array $data, array $arguments, ?EmployeeRequest $record = null) use ($resolve): void {
                app(DailyWorkerPay::class)->decide($record ?? $resolve($arguments), filter_var($data['paid'], FILTER_VALIDATE_BOOLEAN), $data['note'] ?? null, self::user());
                Notification::make()->title('Keputusan HRD disimpan. Upah minggu itu dihitung ulang saat penggajian dibuat/dihitung ulang.')->success()->send();
            });
    }

    private static function user(): User
    {
        /** @var User */
        return auth()->user();
    }
}
