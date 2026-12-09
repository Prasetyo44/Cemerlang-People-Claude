<?php

namespace App\Filament\Pages;

use App\Enums\PayFrequency;
use App\Enums\PayrollStatus;
use App\Models\PayrollRun;
use App\Models\User;
use App\Services\AnnualTaxReport;
use App\Services\MenuAccess;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Collection;
use Livewire\Attributes\Url;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use UnitEnum;

/**
 * Bahan bukti potong PPh 21 tahunan (1721-A1) per karyawan, dari slip gaji bulanan yang sudah dikonfirmasi.
 */
class AnnualTax extends Page
{
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedDocumentCheck;

    protected static string|UnitEnum|null $navigationGroup = 'Payroll';

    protected static ?string $slug = 'pajak-tahunan';

    protected static ?string $navigationLabel = 'Bukti Potong 1721-A1';

    protected static ?string $title = 'Bukti Potong PPh 21 Tahunan (1721-A1)';

    protected static ?int $navigationSort = 14;

    protected string $view = 'filament.pages.annual-tax';

    #[Url]
    public ?int $year = null;

    public static function canAccess(): bool
    {
        /** @var User|null $user */
        $user = auth()->user();

        return ($user?->hasAnyRole([User::ROLE_DIRECTOR, User::ROLE_FINANCE]) ?? false) && MenuAccess::allows($user, 'payroll');
    }

    public function mount(): void
    {
        $this->year ??= self::latestYear();
    }

    public static function latestYear(): int
    {
        $latest = PayrollRun::query()
            ->where('frequency', PayFrequency::Monthly)
            ->whereIn('status', [PayrollStatus::Final, PayrollStatus::Paid])
            ->max('period_end');

        return $latest !== null ? (int) substr((string) $latest, 0, 4) : (int) now()->year;
    }

    public function getSubheading(): string
    {
        return 'Dijumlahkan otomatis dari slip gaji bulanan yang sudah dikonfirmasi Direksi. Serahkan Excel-nya ke petugas pajak untuk diisi ke e-Bupot/Coretax, atau cetak per karyawan.';
    }

    /**
     * @return Collection<int, array<string, mixed>>
     */
    public function getRows(): Collection
    {
        return app(AnnualTaxReport::class)->forYear((int) $this->year);
    }

    public function noteFor(array $row): string
    {
        return app(AnnualTaxReport::class)->note($row);
    }

    protected function getHeaderActions(): array
    {
        $current = (int) now()->year;

        return [
            Action::make('year')
                ->label(fn (): string => 'Tahun '.$this->year)
                ->icon(Heroicon::OutlinedCalendar)
                ->color('gray')
                ->fillForm(fn (): array => ['year' => $this->year])
                ->schema([
                    Select::make('year')->label('Tahun pajak')->required()
                        ->options(collect(range($current, $current - 5))->mapWithKeys(fn (int $year): array => [$year => (string) $year])->all()),
                ])
                ->action(fn (array $data) => $this->year = (int) $data['year']),
            Action::make('download')
                ->label('Unduh Excel')
                ->icon(Heroicon::OutlinedArrowDownTray)
                ->action(function (AnnualTaxReport $report): BinaryFileResponse {
                    return response()->download($report->excel((int) $this->year), "1721-A1-{$this->year}.xlsx", [
                        'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
                    ])->deleteFileAfterSend();
                }),
        ];
    }
}
