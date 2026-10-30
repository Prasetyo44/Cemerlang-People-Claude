<?php

namespace App\Providers\Filament;

use App\Filament\AvatarProviders\InitialsAvatarProvider;
use App\Filament\Pages\SecurityClock;
use App\Http\Middleware\RestrictSecurityGuardAccess;
use Filament\Auth\Pages\Login;
use Filament\Http\Middleware\Authenticate;
use Filament\Http\Middleware\AuthenticateSession;
use Filament\Http\Middleware\DisableBladeIconComponents;
use Filament\Http\Middleware\DispatchServingFilamentEvent;
use Filament\Navigation\NavigationBuilder;
use Filament\Navigation\NavigationGroup;
use Filament\Panel;
use Filament\PanelProvider;
use Filament\Support\Colors\Color;
use Filament\View\PanelsRenderHook;
use Illuminate\Contracts\View\View;
use Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\View\Middleware\ShareErrorsFromSession;

class AdminPanelProvider extends PanelProvider
{
    /**
     * Gradasi warna merek (#8a1538 = shade 700). Dibuat manual karena palet otomatis Filament terlalu terang untuk merah marun,
     * sehingga tombol utama tampak pink pucat.
     *
     * @return array<int, string>
     */
    public static function brandPalette(): array
    {
        $shades = [50 => [0.975, 0.013], 100 => [0.945, 0.03], 200 => [0.89, 0.06], 300 => [0.8, 0.1], 400 => [0.68, 0.15], 500 => [0.57, 0.17],
            600 => [0.49, 0.165], 700 => [0.42, 0.15], 800 => [0.36, 0.12], 900 => [0.31, 0.095], 950 => [0.22, 0.07]];

        return array_map(fn (array $shade): string => "oklch({$shade[0]} {$shade[1]} 10.5)", $shades);
    }

    public function panel(Panel $panel): Panel
    {
        return $panel
            ->default()
            ->id('admin')
            ->path('')
            ->login()
            ->passwordReset()
            ->profile(isSimple: false)
            ->brandName('Cemerlang People')
            ->brandLogo(fn (): View => view('filament.brand-logo'))
            ->brandLogoHeight('2.25rem')
            ->favicon(asset('favicon.svg'))
            ->font('Inter')
            ->defaultAvatarProvider(InitialsAvatarProvider::class)
            ->colors([
                'primary' => self::brandPalette(),
                'gray' => Color::Slate,
            ])
            ->databaseNotifications()
            ->databaseNotificationsPolling('60s')
            ->sidebarCollapsibleOnDesktop()
            ->renderHook(PanelsRenderHook::HEAD_END, fn (): View => view('filament.theme-styles'))
            ->renderHook(PanelsRenderHook::SIMPLE_LAYOUT_START, fn (): View => view('filament.login-hero'), scopes: Login::class)
            ->navigationGroups([
                NavigationGroup::make('Pengajuan'),
                NavigationGroup::make('Absensi'),
                NavigationGroup::make('Lapangan'),
                NavigationGroup::make('Aset & Umum'),
                NavigationGroup::make('Payroll'),
                NavigationGroup::make('Karyawan'),
                NavigationGroup::make('Pengaturan'),
                NavigationGroup::make('Sistem'),
            ])
            ->navigation(fn (NavigationBuilder $builder): NavigationBuilder|bool => auth()->user()?->isSecurityGuard() && ! auth()->user()->isHrd()
                ? $builder->items(SecurityClock::getNavigationItems())
                : true)
            ->discoverResources(in: app_path('Filament/Resources'), for: 'App\Filament\Resources')
            ->discoverPages(in: app_path('Filament/Pages'), for: 'App\Filament\Pages')
            ->discoverWidgets(in: app_path('Filament/Widgets'), for: 'App\Filament\Widgets')
            ->middleware([
                EncryptCookies::class,
                AddQueuedCookiesToResponse::class,
                StartSession::class,
                AuthenticateSession::class,
                ShareErrorsFromSession::class,
                PreventRequestForgery::class,
                SubstituteBindings::class,
                DisableBladeIconComponents::class,
                DispatchServingFilamentEvent::class,
            ])
            ->authMiddleware([
                Authenticate::class,
                RestrictSecurityGuardAccess::class,
            ]);
    }
}
