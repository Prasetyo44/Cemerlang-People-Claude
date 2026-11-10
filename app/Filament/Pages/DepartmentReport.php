<?php

namespace App\Filament\Pages;

use App\Exceptions\BusinessRuleException;
use App\Models\Department;
use App\Models\DepartmentKpi;
use App\Models\User;
use App\Services\DepartmentPerformance;
use App\Services\MenuAccess;
use BackedEnum;
use Carbon\CarbonImmutable;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Collection;
use Livewire\Attributes\Url;

/**
 * Laporan kinerja per departemen untuk manajemen: nilai tiap departemen, grafik tren, dan target vs realisasi per KPI.
 * Direksi/IT mengisi target, Kepala departemen mengisi realisasi; KPI otomatis dihitung dari data aplikasi.
 */
class DepartmentReport extends Page
{
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedPresentationChartBar;

    protected static ?string $slug = 'laporan-departemen';

    protected static ?string $navigationLabel = 'Laporan Departemen';

    protected static ?string $title = 'Laporan Departemen';

    protected static ?int $navigationSort = 2;

    protected string $view = 'filament.pages.department-report';

    #[Url(as: 'bulan')]
    public string $month = '';

    #[Url(as: 'departemen')]
    public ?int $departmentId = null;

    /** @var array<int|string, string|null> */
    public array $targets = [];

    /** @var array<int|string, string|null> */
    public array $actuals = [];

    /** @var array<int|string, string|null> */
    public array $notes = [];

    /** @var array<string, mixed>|null */
    private ?array $reportCache = null;

    public static function canAccess(): bool
    {
        /** @var User|null $user */
        $user = auth()->user();

        return $user !== null && MenuAccess::allows($user, 'department_reports') && app(DepartmentPerformance::class)->departmentsFor($user)->isNotEmpty();
    }

    public function getSubheading(): ?string
    {
        return $this->department() === null
            ? 'Nilai tiap departemen = rata-rata pencapaian KPI-nya (dengan bobot). Hijau: 100% ke atas, kuning: hampir, merah: kurang. Klik departemen untuk melihat rinciannya.'
            : null;
    }

    public function mount(): void
    {
        if (! preg_match('/^\d{4}-\d{2}$/', $this->month)) {
            $this->month = now()->format('Y-m');
        }

        $departments = $this->departments();

        if ($this->departmentId !== null && ! $departments->contains('id', $this->departmentId)) {
            $this->departmentId = null;
        }

        if ($this->departmentId === null && $departments->count() === 1) {
            $this->departmentId = $departments->first()->id;
        }

        $this->loadInputs();
    }

    public function updatedMonth(): void
    {
        $this->reportCache = null;
        $this->loadInputs();
    }

    public function updatedDepartmentId(): void
    {
        if ($this->departmentId !== null && ! $this->departments()->contains('id', $this->departmentId)) {
            $this->departmentId = null;
        }

        $this->reportCache = null;
        $this->loadInputs();
    }

    public function openDepartment(?int $departmentId): void
    {
        $this->departmentId = $departmentId;
        $this->updatedDepartmentId();
    }

    /**
     * @return Collection<int, Department>
     */
    public function departments(): Collection
    {
        return app(DepartmentPerformance::class)->departmentsFor($this->user());
    }

    public function department(): ?Department
    {
        return $this->departmentId === null ? null : $this->departments()->firstWhere('id', $this->departmentId);
    }

    public function period(): CarbonImmutable
    {
        return preg_match('/^\d{4}-\d{2}$/', $this->month) === 1
            ? CarbonImmutable::createFromFormat('Y-m-d', $this->month.'-01')->startOfDay()
            : CarbonImmutable::now()->startOfMonth();
    }

    /**
     * @return array<string, string>
     */
    public function monthOptions(): array
    {
        return collect(range(-1, 11))
            ->mapWithKeys(function (int $back): array {
                $month = CarbonImmutable::now()->startOfMonth()->subMonthsNoOverflow($back);

                return [$month->format('Y-m') => $month->translatedFormat('F Y')];
            })
            ->all();
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function overview(): array
    {
        return app(DepartmentPerformance::class)->overview($this->departments(), $this->period());
    }

    /**
     * @return array<string, mixed>|null
     */
    public function report(): ?array
    {
        $department = $this->department();

        if ($department === null) {
            return null;
        }

        return $this->reportCache ??= app(DepartmentPerformance::class)->report($department, $this->period());
    }

    /**
     * @return list<array{month: string, score: float|null}>
     */
    public function trend(): array
    {
        $department = $this->department();

        return $department === null ? [] : app(DepartmentPerformance::class)->trend($department, $this->period());
    }

    /**
     * @return list<array{month: string, target: float|null, actual: float|null}>
     */
    public function kpiTrend(DepartmentKpi $kpi): array
    {
        return app(DepartmentPerformance::class)->kpiTrend($kpi, $this->period());
    }

    public function canEditTargets(): bool
    {
        return DepartmentPerformance::canManageTargets($this->user());
    }

    public function canEditActuals(): bool
    {
        $department = $this->department();

        return $department !== null
            && ! $this->period()->isAfter(CarbonImmutable::now()->startOfMonth())
            && app(DepartmentPerformance::class)->canFillActuals($this->user(), $department);
    }

    public function save(): void
    {
        $department = $this->department();

        if ($department === null) {
            return;
        }

        $service = app(DepartmentPerformance::class);

        foreach ([...$this->targets, ...$this->actuals] as $kpiId => $value) {
            if (filled($value) && DepartmentPerformance::parseNumber($value) === null) {
                Notification::make()->title('Ada angka yang tidak bisa dibaca')->body('Isi angka saja, misalnya 1.250.000 atau 97,5.')->danger()->send();

                return;
            }
        }

        try {
            if ($this->canEditTargets()) {
                $service->saveTargets($this->user(), $department, $this->period(), $this->targets);
            }

            if ($this->canEditActuals()) {
                $service->saveActuals($this->user(), $department, $this->period(), $this->actuals, $this->notes);
            }
        } catch (BusinessRuleException $exception) {
            Notification::make()->title($exception->getMessage())->danger()->send();

            return;
        }

        $this->reportCache = null;
        $this->loadInputs();
        Notification::make()->title('Laporan '.$department->name.' disimpan')->success()->send();
    }

    public function copyPreviousTargets(): void
    {
        $department = $this->department();

        if ($department === null || ! $this->canEditTargets()) {
            return;
        }

        $copied = app(DepartmentPerformance::class)->copyPreviousTargets($this->user(), $department, $this->period());
        $this->reportCache = null;
        $this->loadInputs();

        Notification::make()->title($copied > 0 ? "{$copied} target disalin dari bulan lalu." : 'Tidak ada target bulan lalu yang perlu disalin.')->success()->send();
    }

    /**
     * Angka sesuai satuan: "Rp1.250.000", "97,5%", "12 order".
     */
    public static function formatValue(?float $value, string $unit): string
    {
        if ($value === null) {
            return '-';
        }

        $number = number_format($value, fmod($value, 1.0) === 0.0 ? 0 : (abs($value) < 10 ? 2 : 1), ',', '.');

        return match ($unit) {
            'Rp' => 'Rp'.$number,
            '%' => $number.'%',
            default => $number.' '.$unit,
        };
    }

    public static function inputValue(?float $value): ?string
    {
        if ($value === null) {
            return null;
        }

        return fmod($value, 1.0) === 0.0 ? number_format($value, 0, ',', '.') : rtrim(number_format($value, 2, ',', '.'), '0');
    }

    private function loadInputs(): void
    {
        $report = $this->report();
        $this->targets = [];
        $this->actuals = [];
        $this->notes = [];

        foreach ($report['rows'] ?? [] as $row) {
            $id = $row['kpi']->id;
            $this->targets[$id] = self::inputValue($row['target']);
            $this->notes[$id] = $row['note'];

            if (! $row['automatic']) {
                $this->actuals[$id] = self::inputValue($row['actual']);
            }
        }
    }

    private function user(): User
    {
        /** @var User $user */
        $user = auth()->user();

        return $user;
    }
}
