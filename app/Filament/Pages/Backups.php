<?php

namespace App\Filament\Pages;

use App\Models\User;
use App\Services\BackupService;
use BackedEnum;
use Carbon\CarbonImmutable;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Collection;
use UnitEnum;

/**
 * Tim IT melihat, membuat, dan mengunduh cadangan data. Cadangan berisi data gaji, jadi hanya untuk super admin.
 */
class Backups extends Page
{
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedCircleStack;

    protected static string|UnitEnum|null $navigationGroup = 'Sistem';

    protected static ?string $slug = 'cadangan-data';

    protected static ?string $navigationLabel = 'Cadangan Data';

    protected static ?string $title = 'Cadangan Data';

    protected static ?int $navigationSort = 40;

    protected string $view = 'filament.pages.backups';

    public static function canAccess(): bool
    {
        /** @var User|null $user */
        $user = auth()->user();

        return $user?->hasRole(User::ROLE_SUPER_ADMIN) ?? false;
    }

    public function getSubheading(): string
    {
        return 'Server membuat cadangan database dan semua file unggahan setiap malam pukul 01.30, disimpan '.BackupService::KEEP_DAYS.' hari. '
            .'Unduh salinannya minimal seminggu sekali dan simpan di tempat lain (misalnya Google Drive kantor), supaya data aman walau server rusak.';
    }

    /**
     * @return Collection<int, array{name: string, size: int, created_at: CarbonImmutable}>
     */
    public function getBackups(): Collection
    {
        return app(BackupService::class)->all();
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('create')
                ->label('Buat cadangan sekarang')
                ->icon(Heroicon::OutlinedPlus)
                ->action(function (BackupService $backups): void {
                    $name = $backups->create();
                    Notification::make()->title('Cadangan dibuat')->body($name)->success()->send();
                }),
        ];
    }
}
