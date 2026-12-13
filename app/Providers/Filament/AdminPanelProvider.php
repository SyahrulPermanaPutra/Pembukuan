<?php

namespace App\Providers\Filament;

use App\Http\Middleware\AdminIdleTimeout;
use App\Http\Middleware\EnsurePanelLine;
use App\Http\Middleware\SecurityHeaders;
use App\Support\BrandAvatar;
use App\Support\PortalDomains;
use Filament\Http\Middleware\Authenticate;
use Filament\Http\Middleware\AuthenticateSession;
use Filament\Http\Middleware\DisableBladeIconComponents;
use Filament\Http\Middleware\DispatchServingFilamentEvent;
use Filament\Navigation\NavigationGroup;
use Filament\Pages\Dashboard;
use Filament\Panel;
use Filament\PanelProvider;
use Filament\View\PanelsRenderHook;
use Filament\Widgets\AccountWidget;
use Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\View\Middleware\ShareErrorsFromSession;

/**
 * Satu panel admin untuk semua modul (Kasir, Jadwal, nantinya Absensi).
 * Login memakai halaman /login aplikasi (rate limit + login_logs), bukan login bawaan Filament.
 */
class AdminPanelProvider extends PanelProvider
{
    public function panel(Panel $panel): Panel
    {
        return $panel
            ->default()
            ->id('admin')
            ->path(config('app.admin_path'))
            ->domains(array_filter([PortalDomains::domain(PortalDomains::ADMIN)]))
            ->brandName(config('app.name'))
            ->brandLogo(fn () => view('filament.brand'))
            ->brandLogoHeight('2.5rem')
            ->favicon(asset('images/website/logo-mark.png'))
            ->defaultAvatarProvider(BrandAvatar::class)
            ->colors([
                'primary' => '#1F5C3A', // hijau Degan Ndhul, sama dengan portal & website
            ])
            ->navigationGroups([
                NavigationGroup::make('Kasir'),
                NavigationGroup::make('Jadwal'),
                NavigationGroup::make('Absensi'),
                NavigationGroup::make('Stok'),
                NavigationGroup::make('Penggajian'),
                NavigationGroup::make('Master Data'),
                NavigationGroup::make('Keamanan')->collapsed(),
            ])
            ->discoverResources(in: app_path('Filament/Resources'), for: 'App\Filament\Resources')
            ->discoverClusters(in: app_path('Filament/Clusters'), for: 'App\Filament\Clusters')
            ->discoverPages(in: app_path('Filament/Pages'), for: 'App\Filament\Pages')
            ->pages([
                Dashboard::class,
            ])
            ->discoverWidgets(in: app_path('Filament/Widgets'), for: 'App\Filament\Widgets')
            ->widgets([
                AccountWidget::class,
            ])
            // Peringatan di setiap halaman selama masih ada password/PIN bawaan seeder.
            ->renderHook(PanelsRenderHook::CONTENT_START, fn () => view('filament.default-credentials-warning'))
            // Lini bisnis aktif (semua data panel disaring ke lini ini); klik untuk ganti.
            ->renderHook(PanelsRenderHook::USER_MENU_BEFORE, fn () => view('filament.business-line-switcher'))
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
                SecurityHeaders::class,
            ])
            ->authMiddleware([
                Authenticate::class,
                AdminIdleTimeout::class,
                EnsurePanelLine::class,
            ]);
    }
}
