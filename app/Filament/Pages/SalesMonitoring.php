<?php

namespace App\Filament\Pages;

use App\Models\Department;
use App\Models\User;
use App\Services\MenuAccess;
use App\Services\SalesMonitor;
use BackedEnum;
use Carbon\CarbonImmutable;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Collection;
use Livewire\Attributes\Url;
use UnitEnum;

/**
 * Pantauan kunjungan per tim sales untuk Direksi/GM: siapa sudah/belum kunjungan, hasilnya, peta, dan tindak lanjut yang terlambat.
 */
class SalesMonitoring extends Page
{
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedPresentationChartLine;

    protected static string|UnitEnum|null $navigationGroup = 'Lapangan';

    protected static ?string $slug = 'pantauan-sales';

    protected static ?string $navigationLabel = 'Pantauan Sales';

    protected static ?string $title = 'Pantauan Sales';

    protected static ?int $navigationSort = 1;

    protected string $view = 'filament.pages.sales-monitoring';

    #[Url]
    public ?int $team = null;

    #[Url]
    public ?string $date = null;

    public static function canAccess(): bool
    {
        /** @var User|null $user */
        $user = auth()->user();

        if ($user === null || $user->isSecurityGuard() && ! $user->isHrd() || ! MenuAccess::allows($user, 'visits')) {
            return false;
        }

        return SalesMonitor::seesEverything($user) || app(SalesMonitor::class)->teamsFor($user)->isNotEmpty();
    }

    public function mount(): void
    {
        $this->date ??= today()->toDateString();
        $teams = $this->getTeams();

        if ($teams->isNotEmpty() && ! $teams->contains('id', $this->team)) {
            $this->team = $teams->first()->id;
        }
    }

    public function getSubheading(): string
    {
        return 'Kunjungan harian tiap sales per tim, dari laporan kunjungan di aplikasi HP (foto + GPS). Tim diatur di menu Departemen (centang "Tim sales").';
    }

    /**
     * @return Collection<int, Department>
     */
    public function getTeams(): Collection
    {
        return app(SalesMonitor::class)->teamsFor(auth()->user());
    }

    public function selectedDate(): CarbonImmutable
    {
        $date = CarbonImmutable::make($this->date) ?? CarbonImmutable::today();

        return $date->isFuture() ? CarbonImmutable::today() : $date->startOfDay();
    }

    /**
     * @return array<string, mixed>|null
     */
    public function getSummary(): ?array
    {
        $team = $this->getTeams()->firstWhere('id', $this->team);

        return $team === null ? null : ['team' => $team, ...app(SalesMonitor::class)->summary($team, auth()->user(), $this->selectedDate())];
    }

    public function selectTeam(int $team): void
    {
        $this->team = $team;
    }

    public function shiftDay(int $days): void
    {
        $this->date = $this->selectedDate()->addDays($days)->min(CarbonImmutable::today())->toDateString();
    }
}
