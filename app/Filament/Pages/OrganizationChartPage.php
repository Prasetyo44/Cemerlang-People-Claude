<?php

namespace App\Filament\Pages;

use App\Models\Department;
use App\Services\OrganizationChart;
use BackedEnum;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Url;
use UnitEnum;

/**
 * Bagan struktur organisasi otomatis dari data karyawan: per orang (garis atasan-bawahan) atau per departemen.
 */
class OrganizationChartPage extends Page
{
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedRectangleGroup;

    protected static string|UnitEnum|null $navigationGroup = 'Karyawan';

    protected static ?string $slug = 'struktur-organisasi';

    protected static ?string $navigationLabel = 'Struktur Organisasi';

    protected static ?string $title = 'Struktur Organisasi';

    protected static ?int $navigationSort = 46;

    protected string $view = 'filament.pages.organization-chart';

    #[Url(as: 'tampilan')]
    public string $mode = 'orang';

    #[Url(as: 'departemen')]
    public ?string $departmentId = null;

    public static function canAccess(): bool
    {
        return OrganizationChart::canView(auth()->user());
    }

    public function getSubheading(): ?string
    {
        return 'Dibuat otomatis dari kolom Atasan langsung dan Departemen di Data Karyawan, jadi selalu ikut berubah saat ada karyawan baru, mutasi, atau promosi.';
    }

    public function setMode(string $mode): void
    {
        $this->mode = in_array($mode, ['orang', 'departemen'], true) ? $mode : 'orang';
    }

    /**
     * @return array{roots: list<array<string, mixed>>, total: int}
     */
    #[Computed]
    public function people(): array
    {
        return app(OrganizationChart::class)->people(filled($this->departmentId) ? (int) $this->departmentId : null);
    }

    /**
     * @return list<array<string, mixed>>
     */
    #[Computed]
    public function departmentTree(): array
    {
        return app(OrganizationChart::class)->departments();
    }

    /**
     * @return array<int, string>
     */
    #[Computed]
    public function departmentOptions(): array
    {
        return Department::query()->where('is_active', true)->orderBy('name')->pluck('name', 'id')->all();
    }

    /**
     * Karyawan tanpa atasan, hanya ditampilkan ke HRD supaya datanya dilengkapi.
     *
     * @return list<array<string, mixed>>
     */
    #[Computed]
    public function missingSupervisor(): array
    {
        if (! (auth()->user()?->isHrd() ?? false)) {
            return [];
        }

        $chart = app(OrganizationChart::class);

        return $chart->withoutSupervisor()->map(fn ($employee): array => $chart->node($employee))->all();
    }
}
