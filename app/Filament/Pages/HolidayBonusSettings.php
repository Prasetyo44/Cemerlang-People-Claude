<?php

namespace App\Filament\Pages;

use App\Exceptions\BusinessRuleException;
use App\Filament\Resources\PayrollRuns\PayrollRunResource;
use App\Models\PayrollLine;
use App\Models\PayrollRun;
use App\Models\User;
use App\Services\HolidayBonusCalculator;
use App\Services\MenuAccess;
use App\Services\PayrollService;
use BackedEnum;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Collection;
use Livewire\Attributes\Url;
use UnitEnum;

/**
 * Direksi mengatur THR final semua karyawan dalam satu tabel: tambah/kurangi per orang, pakai pengali (misal 1,5 bulan),
 * atau kembalikan ke hitungan sistem. Hanya untuk penggajian draft yang sudah ditandai membayar THR.
 */
class HolidayBonusSettings extends Page
{
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedGift;

    protected static string|UnitEnum|null $navigationGroup = 'Payroll';

    protected static ?string $slug = 'thr';

    protected static ?string $navigationLabel = 'THR';

    protected static ?string $title = 'Atur THR';

    protected static ?int $navigationSort = 15;

    protected string $view = 'filament.pages.holiday-bonus';

    #[Url(as: 'penggajian')]
    public ?int $runId = null;

    /**
     * THR final per slip (id slip => nominal), diisi dari tabel.
     *
     * @var array<int|string, int|string|null>
     */
    public array $amounts = [];

    public string $multiplier = '1';

    public static function canAccess(): bool
    {
        /** @var User|null $user */
        $user = auth()->user();

        return ($user?->hasRole(User::ROLE_DIRECTOR) ?? false) && MenuAccess::allows($user, 'payroll');
    }

    public function getSubheading(): string
    {
        return 'Sistem menghitung THR dari masa kerja: 12 bulan atau lebih = 1 bulan upah (gaji pokok + tunjangan tetap), 1–11 bulan = sebanding, '
            .'Harian Lepas = upah 12 bulan terakhir ÷ 12. Di sini Direksi bisa menambah atau mengurangi THR tiap orang sebelum gaji dikonfirmasi.';
    }

    public function mount(): void
    {
        $runs = $this->runs();

        if ($this->runId === null || ! $runs->contains('id', $this->runId)) {
            $this->runId = $runs->first()?->id;
        }

        $this->loadAmounts();
    }

    public function updatedRunId(): void
    {
        $this->loadAmounts();
    }

    /**
     * Penggajian draft yang membayar THR.
     *
     * @return Collection<int, PayrollRun>
     */
    public function runs(): Collection
    {
        return PayrollRun::query()->whereNotNull('holiday_date')->where('status', 'draft')->orderByDesc('period_start')->get();
    }

    public function run(): ?PayrollRun
    {
        return $this->runId === null ? null : $this->runs()->firstWhere('id', $this->runId);
    }

    /**
     * Baris tabel: slip, masa kerja, hitungan sistem, dan apakah slip milik Direksi yang sedang membuka.
     *
     * @return Collection<int, array{line: PayrollLine, months: int, system: int, note: string|null, own: bool}>
     */
    public function rows(): Collection
    {
        $run = $this->run();

        if ($run === null) {
            return collect();
        }

        $calculator = app(HolidayBonusCalculator::class);
        $ownEmployeeId = $this->user()->employee?->id;

        return $run->lines()->with('employee.payrollProfile')->get()->map(function (PayrollLine $line) use ($calculator, $run, $ownEmployeeId): array {
            $profile = $line->employee?->payrollProfile;
            $result = $profile !== null && $line->employee !== null ? $calculator->calculate($line->employee, $profile, $run) : ['amount' => $line->holiday_bonus, 'months' => 0, 'note' => null];

            return ['line' => $line, 'months' => $result['months'], 'system' => $result['amount'], 'note' => $result['amount'] === 0 ? $result['note'] : null, 'own' => $line->employee_id === $ownEmployeeId];
        });
    }

    public function applyMultiplier(): void
    {
        $multiplier = (float) str_replace(',', '.', $this->multiplier);

        if ($multiplier < 0 || $multiplier > 10) {
            Notification::make()->title('Pengali harus antara 0 dan 10.')->danger()->send();

            return;
        }

        foreach ($this->rows() as $row) {
            if (! $row['own']) {
                $this->amounts[$row['line']->id] = (int) round($row['system'] * $multiplier);
            }
        }

        Notification::make()->title("THR semua karyawan diisi {$this->multiplier} × hitungan sistem. Tekan \"Simpan THR\" untuk menyimpan.")->info()->send();
    }

    public function resetToSystem(): void
    {
        foreach ($this->rows() as $row) {
            if (! $row['own']) {
                $this->amounts[$row['line']->id] = $row['system'];
            }
        }
    }

    public function save(): void
    {
        $run = $this->run();
        abort_if($run === null, 404);

        $values = [];

        foreach ($this->rows() as $row) {
            $input = $this->amounts[$row['line']->id] ?? null;
            $amount = $input === null || $input === '' ? null : (int) preg_replace('/[^0-9]/', '', (string) $input);
            $values[$row['line']->id] = $amount === null || $amount === $row['system'] ? null : $amount;
        }

        try {
            $changed = app(PayrollService::class)->setHolidayBonuses($run, $values, $this->user());
        } catch (BusinessRuleException $exception) {
            Notification::make()->title($exception->getMessage())->danger()->send();

            return;
        }

        $this->loadAmounts();

        Notification::make()
            ->title("THR disimpan ({$changed} orang berubah). Total THR Rp".number_format((int) $run->lines()->sum('holiday_bonus'), 0, ',', '.').'.')
            ->success()
            ->send();
    }

    public function payrollUrl(): ?string
    {
        return $this->runId === null ? null : PayrollRunResource::getUrl('view', ['record' => $this->runId]);
    }

    private function loadAmounts(): void
    {
        $this->amounts = $this->run()?->lines()->pluck('holiday_bonus', 'id')->all() ?? [];
    }

    private function user(): User
    {
        /** @var User $user */
        $user = auth()->user();

        return $user;
    }
}
