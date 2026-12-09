<?php

namespace App\Filament\Pages;

use App\Models\SecurityAttendance;
use App\Models\SecurityGuard;
use App\Models\User;
use App\Services\MenuAccess;
use App\Services\SecurityAttendanceService;
use BackedEnum;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Collection;
use Livewire\Attributes\Computed;

/**
 * Halaman absen jaga untuk petugas security pihak ketiga, dibuka dari browser HP. Lokasi diambil dari GPS HP.
 */
class SecurityClock extends Page
{
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedMapPin;

    protected static ?string $slug = 'absen-jaga';

    protected static ?string $navigationLabel = 'Absen Jaga';

    protected static ?string $title = 'Absen Jaga';

    protected string $view = 'filament.pages.security-clock';

    public static function canAccess(): bool
    {
        /** @var User|null $user */
        $user = auth()->user();

        return $user?->securityGuard !== null && MenuAccess::allows($user, 'security');
    }

    #[Computed]
    public function securityGuard(): SecurityGuard
    {
        return auth()->user()->securityGuard->load(['branch', 'shift']);
    }

    #[Computed]
    public function openShift(): ?SecurityAttendance
    {
        return app(SecurityAttendanceService::class)->openShift($this->securityGuard, now()->toImmutable());
    }

    /**
     * @return Collection<int, SecurityAttendance>
     */
    #[Computed]
    public function recent(): Collection
    {
        return $this->securityGuard->attendances()->latest('check_in_at')->limit(10)->get();
    }

    public function clock(string $direction, float $latitude, float $longitude, ?int $accuracy = null): void
    {
        abort_unless(in_array($direction, ['in', 'out'], true), 422);

        $attendance = app(SecurityAttendanceService::class)->clockByGps($this->securityGuard, $direction, $latitude, $longitude, $accuracy);

        unset($this->openShift, $this->recent);

        Notification::make()
            ->title($direction === 'in' ? 'Absen masuk tercatat '.$attendance->check_in_at->format('H:i') : 'Absen pulang tercatat '.$attendance->check_out_at->format('H:i'))
            ->body($attendance->late_minutes > 0 && $direction === 'in' ? "Terlambat {$attendance->late_minutes} menit." : null)
            ->success()
            ->send();
    }
}
