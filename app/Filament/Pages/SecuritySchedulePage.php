<?php

namespace App\Filament\Pages;

use App\Models\SecurityGuard;
use App\Models\SecuritySchedule;
use App\Models\Shift;
use App\Models\User;
use App\Services\MenuAccess;
use App\Services\SecurityHandoverService;
use BackedEnum;
use Carbon\CarbonImmutable;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Collection;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Url;
use UnitEnum;

/**
 * Jadwal jaga mingguan security pihak ketiga. HRD menentukan jam kerja (shift security), lalu HRD atau Danru memilih
 * shift setiap petugas per hari langsung di tabel. Petugas lain hanya melihat jadwal di lokasinya.
 */
class SecuritySchedulePage extends Page
{
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedCalendarDays;

    protected static string|UnitEnum|null $navigationGroup = 'Absensi';

    protected static ?string $slug = 'jadwal-jaga';

    protected static ?string $navigationLabel = 'Jadwal Jaga Security';

    protected static ?string $title = 'Jadwal Jaga Security';

    protected static ?int $navigationSort = 41;

    protected string $view = 'filament.pages.security-schedule';

    #[Url(as: 'minggu')]
    public string $weekStart = '';

    public static function canAccess(): bool
    {
        /** @var User|null $user */
        $user = auth()->user();

        return $user !== null && MenuAccess::allows($user, 'security') && (SecurityHandoverService::canManageSchedule($user) || $user->hasRole(User::ROLE_DIRECTOR) || ($user->isSecurityGuard() && $user->securityGuard?->is_active === true));
    }

    public function mount(): void
    {
        $this->weekStart = $this->parsedWeek()->toDateString();
    }

    public function getSubheading(): ?string
    {
        return $this->canEdit()
            ? 'Pilih shift setiap petugas per hari. Kosongkan untuk libur. Jam kerja shift diatur HRD di menu Shift & Jam Kerja (centang "Shift security").'
            : 'Jadwal jaga petugas di lokasi Anda. Perubahan jadwal oleh HRD atau Danru.';
    }

    public function canEdit(): bool
    {
        return SecurityHandoverService::canManageSchedule(auth()->user());
    }

    /**
     * @return list<CarbonImmutable>
     */
    #[Computed]
    public function days(): array
    {
        $start = $this->parsedWeek();

        return array_map(fn (int $offset): CarbonImmutable => $start->addDays($offset), range(0, 6));
    }

    /**
     * @return Collection<int, SecurityGuard>
     */
    #[Computed]
    public function guards(): Collection
    {
        /** @var User $user */
        $user = auth()->user();

        if ($this->canEdit()) {
            return SecurityHandoverService::manageableGuards($user)->with(['branch', 'shift'])->get();
        }

        $branchId = $user->securityGuard?->branch_id;

        return SecurityGuard::query()->with(['branch', 'shift'])->where('is_active', true)
            ->when($branchId !== null, fn ($query) => $query->where('branch_id', $branchId))
            ->orderBy('name')->get();
    }

    /**
     * @return Collection<int, Shift>
     */
    #[Computed]
    public function shifts(): Collection
    {
        return app(SecurityHandoverService::class)->securityShifts();
    }

    /**
     * Jadwal minggu ini, dikelompokkan "guardId|tanggal" => shift_id.
     *
     * @return array<string, int>
     */
    #[Computed]
    public function grid(): array
    {
        $days = $this->days;

        return SecuritySchedule::query()
            ->whereIn('security_guard_id', $this->guards->pluck('id'))
            ->whereDate('work_date', '>=', $days[0]->toDateString())
            ->whereDate('work_date', '<=', $days[6]->toDateString())
            ->get()
            ->mapWithKeys(fn (SecuritySchedule $schedule): array => [$schedule->security_guard_id.'|'.$schedule->work_date->toDateString() => (int) $schedule->shift_id])
            ->all();
    }

    public function setShift(int $guardId, string $date, string $shiftId): void
    {
        $guard = SecurityGuard::query()->findOrFail($guardId);
        $shift = $shiftId === '' ? null : Shift::query()->findOrFail((int) $shiftId);

        app(SecurityHandoverService::class)->setSchedule($guard, CarbonImmutable::parse($date), $shift, auth()->user());
        unset($this->grid);

        Notification::make()->title($guard->name.': '.($shift?->name ?? 'libur').' · '.CarbonImmutable::parse($date)->translatedFormat('D j M'))->success()->send();
    }

    public function previousWeek(): void
    {
        $this->weekStart = $this->parsedWeek()->subWeek()->toDateString();
        unset($this->days, $this->grid);
    }

    public function nextWeek(): void
    {
        $this->weekStart = $this->parsedWeek()->addWeek()->toDateString();
        unset($this->days, $this->grid);
    }

    public function thisWeek(): void
    {
        $this->weekStart = today()->startOfWeek()->toDateString();
        unset($this->days, $this->grid);
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('copy')
                ->label('Salin dari minggu lalu')
                ->icon(Heroicon::OutlinedDocumentDuplicate)
                ->color('gray')
                ->visible(fn (): bool => $this->canEdit())
                ->requiresConfirmation()
                ->modalDescription('Jadwal minggu sebelumnya disalin ke minggu yang sedang dibuka. Jadwal yang sudah diisi tidak ditimpa.')
                ->action(function (SecurityHandoverService $service): void {
                    $copied = $service->copyPreviousWeek($this->parsedWeek(), auth()->user());
                    unset($this->grid);
                    Notification::make()->title($copied > 0 ? "{$copied} jadwal disalin" : 'Tidak ada jadwal yang disalin')->success()->send();
                }),
        ];
    }

    private function parsedWeek(): CarbonImmutable
    {
        try {
            $date = $this->weekStart === '' ? today()->toImmutable() : CarbonImmutable::parse($this->weekStart);
        } catch (\Throwable) {
            $date = today()->toImmutable();
        }

        return $date->startOfWeek();
    }
}
