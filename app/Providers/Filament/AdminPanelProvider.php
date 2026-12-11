<?php

namespace App\Providers\Filament;

use App\Filament\AvatarProviders\InitialsAvatarProvider;
use App\Filament\Pages\Auth\EditProfile;
use App\Filament\Pages\Auth\Login;
use App\Filament\Pages\Auth\Register;
use App\Filament\Pages\MyBiodata;
use App\Filament\Pages\SecurityClock;
use App\Filament\Pages\SecuritySchedulePage;
use App\Filament\Resources\GatePasses\GatePassResource;
use App\Filament\Resources\SecurityHandovers\SecurityHandoverResource;
use App\Filament\Resources\SecurityPostItems\SecurityPostItemResource;
use App\Filament\Resources\SupplierVehicleChecks\SupplierVehicleCheckResource;
use App\Http\Middleware\RequireTwoFactorSetup;
use App\Http\Middleware\RestrictSecurityGuardAccess;
use App\Http\Middleware\RestrictUnapprovedRegistration;
use App\Services\FeatureSwitch;
use Filament\Auth\MultiFactor\App\AppAuthentication;
use Filament\Http\Middleware\Authenticate;
use Filament\Http\Middleware\AuthenticateSession;
use Filament\Http\Middleware\DisableBladeIconComponents;
use Filament\Http\Middleware\DispatchServingFilamentEvent;
use Filament\Navigation\NavigationBuilder;
use Filament\Navigation\NavigationGroup;
use Filament\Panel;
use Filament\PanelProvider;
use Filament\Support\Colors\Color;
use Filament\Support\Enums\Width;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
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
     * Arang hangat (hampir hitam) untuk tombol utama, tab aktif, dan centang: tampilan tenang ala dasbor modern.
     * Warna kuning emas dipakai sebagai aksen lewat CSS (--cp-gold), bukan sebagai warna tombol, supaya teks tetap terbaca.
     *
     * @return array<int, string>
     */
    public static function brandPalette(): array
    {
        $shades = [50 => [0.975, 0.006], 100 => [0.945, 0.008], 200 => [0.885, 0.01], 300 => [0.78, 0.012], 400 => [0.62, 0.012], 500 => [0.45, 0.011],
            600 => [0.25, 0.009], 700 => [0.21, 0.008], 800 => [0.18, 0.007], 900 => [0.15, 0.006], 950 => [0.11, 0.005]];

        return array_map(fn (array $shade): string => "oklch({$shade[0]} {$shade[1]} 75)", $shades);
    }

    /**
     * Di layar HP semua tabel tampil bertumpuk (satu kartu per baris, kolom ke bawah),
     * supaya status, jam, dan tombol tidak tersembunyi di sisi kanan yang harus digeser.
     * Tabel kosong memakai ikon kotak masuk (bukan tanda silang yang terkesan error).
     */
    public function boot(): void
    {
        Table::configureUsing(fn (Table $table): Table => $table
            ->stackedOnMobile()
            ->emptyStateIcon(Heroicon::OutlinedInbox));
    }

    public function panel(Panel $panel): Panel
    {
        return $panel
            ->default()
            ->id('admin')
            ->path('')
            ->login(Login::class)
            ->registration(Register::class)
            ->passwordReset()
            ->profile(EditProfile::class, isSimple: false)
            ->multiFactorAuthentication([AppAuthentication::make()->recoverable()->brandName(config('app.brand_name'))])
            ->brandName(config('app.brand_name'))
            ->brandLogo(fn (): View => view('filament.brand-logo'))
            ->brandLogoHeight('2.25rem')
            ->favicon(asset('favicon.png'))
            ->font('Outfit')
            ->maxContentWidth(Width::Full)
            ->sidebarWidth('17rem')
            ->darkMode(false)
            ->spa()
            ->spaUrlExceptions(['*/cetak', '*/lampiran/*', '*/dokumen-karyawan/*', '*/cadangan-data/unduh/*'])
            ->defaultAvatarProvider(InitialsAvatarProvider::class)
            ->colors([
                'primary' => self::brandPalette(),
                'gray' => Color::Stone,
                'warning' => Color::Amber,
            ])
            ->databaseNotifications()
            ->databaseNotificationsPolling('60s')
            ->sidebarCollapsibleOnDesktop()
            ->renderHook(PanelsRenderHook::HEAD_END, fn (): View => view('filament.theme-styles'))
            ->renderHook(PanelsRenderHook::FOOTER, fn (): View => view('filament.copyright'))
            ->renderHook(PanelsRenderHook::SIMPLE_LAYOUT_START, fn (): View => view('filament.login-hero'), scopes: [Login::class, Register::class])
            ->navigationGroups([
                NavigationGroup::make('Pengajuan'),
                NavigationGroup::make('Absensi'),
                NavigationGroup::make('Lapangan'),
                NavigationGroup::make('Aset & Umum'),
                NavigationGroup::make('K3'),
                NavigationGroup::make('Payroll'),
                NavigationGroup::make('Karyawan'),
                NavigationGroup::make('Pengaturan'),
                NavigationGroup::make('Sistem'),
            ])
            ->navigation(fn (NavigationBuilder $builder): NavigationBuilder|bool => match (true) {
                auth()->user()?->awaitsRegistrationApproval() === true => $builder->items(MyBiodata::getNavigationItems()),
                auth()->user()?->isSecurityGuard() && ! auth()->user()->isHrd() && ! FeatureSwitch::isEnabled('security') => $builder->items([]),
                auth()->user()?->isSecurityGuard() && ! auth()->user()->isHrd() => $builder->items([
                    ...SecurityClock::getNavigationItems(),
                    ...GatePassResource::getNavigationItems(),
                    ...SupplierVehicleCheckResource::getNavigationItems(),
                    ...SecurityHandoverResource::getNavigationItems(),
                    ...SecuritySchedulePage::getNavigationItems(),
                    ...(SecurityPostItemResource::canViewAny() ? SecurityPostItemResource::getNavigationItems() : []),
                ]),
                default => true,
            })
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
                RestrictUnapprovedRegistration::class,
                RequireTwoFactorSetup::class,
            ]);
    }
}
