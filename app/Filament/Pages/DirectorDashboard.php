<?php

namespace App\Filament\Pages;

use App\Models\User;
use App\Services\DirectorDashboard as DirectorDashboardReport;
use App\Services\MenuAccess;
use BackedEnum;
use Carbon\CarbonImmutable;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Livewire\Attributes\Url;

/**
 * Dasbor Direksi: jumlah karyawan, kehadiran, keterlambatan per departemen, biaya lembur, biaya gaji, kontrak yang
 * akan habis, rekrutmen, dan karyawan keluar dalam satu halaman. Hanya Direksi karena memuat angka gaji.
 */
class DirectorDashboard extends Page
{
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedPresentationChartLine;

    protected static ?string $slug = 'dasbor-direksi';

    protected static ?string $navigationLabel = 'Dasbor Direksi';

    protected static ?string $title = 'Dasbor Direksi';

    protected static ?int $navigationSort = 1;

    protected string $view = 'filament.pages.director-dashboard';

    #[Url(as: 'bulan')]
    public string $month = '';

    public static function canAccess(): bool
    {
        /** @var User|null $user */
        $user = auth()->user();

        return ($user?->hasRole(User::ROLE_DIRECTOR) ?? false) && MenuAccess::allows($user, 'payroll');
    }

    public function getSubheading(): string
    {
        return 'Ringkasan perusahaan sebulan. Biaya gaji dihitung dari penggajian yang periodenya berakhir di bulan yang dipilih.';
    }

    public function mount(): void
    {
        if (! preg_match('/^\d{4}-\d{2}$/', $this->month)) {
            $this->month = now()->format('Y-m');
        }
    }

    /**
     * Pilihan bulan: 12 bulan terakhir.
     *
     * @return array<string, string>
     */
    public function monthOptions(): array
    {
        return collect(range(0, 11))
            ->mapWithKeys(function (int $back): array {
                $month = CarbonImmutable::now()->startOfMonth()->subMonthsNoOverflow($back);

                return [$month->format('Y-m') => $month->translatedFormat('F Y')];
            })
            ->all();
    }

    /**
     * @return array<string, mixed>
     */
    public function summary(): array
    {
        $month = preg_match('/^\d{4}-\d{2}$/', $this->month) ? CarbonImmutable::createFromFormat('Y-m-d', $this->month.'-01') : CarbonImmutable::now();

        return app(DirectorDashboardReport::class)->summary($month->startOfMonth());
    }
}
