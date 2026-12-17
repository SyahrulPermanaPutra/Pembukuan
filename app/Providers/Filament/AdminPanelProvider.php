<?php

namespace App\Providers\Filament;

use App\Filament\Auth\EditProfile;
use App\Http\Middleware\AdminIdleTimeout;
use App\Http\Middleware\EnsurePanelLine;
use App\Http\Middleware\SecurityHeaders;
use App\Models\BusinessLine;
use App\Support\BrandAvatar;
use App\Support\PanelLine;
use App\Support\PortalDomains;
use Filament\Facades\Filament;
use Filament\Http\Middleware\Authenticate;
use Filament\Http\Middleware\AuthenticateSession;
use Filament\Http\Middleware\DisableBladeIconComponents;
use Filament\Http\Middleware\DispatchServingFilamentEvent;
use Filament\Navigation\NavigationGroup;
use Filament\Pages\Dashboard;
use Filament\Panel;
use Filament\PanelProvider;
use Filament\Support\Facades\FilamentColor;
use Filament\View\PanelsRenderHook;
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
            // Lini aktif bertema (Toko Kopi Tiada Tara, Rubana): nama, logo teks, favicon, dan warna primary ikut lini.
            ->brandName(fn () => self::theme() ? self::line()->name : config('app.name'))
            ->brandLogo(fn () => view('filament.brand', ['theme' => self::theme()]))
            ->brandLogoHeight('2.5rem')
            ->favicon(fn () => asset(($theme = self::theme()) ? "images/{$theme}/favicon.svg" : 'images/website/logo-mark.png'))
            ->defaultAvatarProvider(BrandAvatar::class)
            // Edit profil sendiri (nama, username, email, password) lewat menu avatar.
            ->profile(EditProfile::class, isSimple: false)
            ->colors([
                'primary' => BusinessLine::DEFAULT_COLOR,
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
            // Peringatan di setiap halaman selama masih ada password/PIN bawaan seeder.
            ->renderHook(PanelsRenderHook::CONTENT_START, fn () => view('filament.default-credentials-warning'))
            // Lini bisnis aktif (semua data panel disaring ke lini ini); klik untuk ganti.
            ->renderHook(PanelsRenderHook::USER_MENU_BEFORE, fn () => view('filament.business-line-switcher'))
            // Layar tunggu berlogo lini tujuan selama pindah lini (memuat ulang dashboard terasa lama tanpa ini).
            ->renderHook(PanelsRenderHook::BODY_END, fn () => view('filament.line-switch-overlay'))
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

    public function boot(): void
    {
        // Warna panel didaftarkan sebelum sesi dibaca; daftar ulang setelah sesi ada agar ikut lini aktif.
        Filament::serving(fn () => FilamentColor::register([
            'primary' => self::line()->brandColor(),
        ]));
    }

    /**
     * Tema lini aktif di panel (null = hijau Degan Ndhul).
     */
    private static function theme(): ?string
    {
        return self::line()->theme();
    }

    /**
     * Lini aktif panel, diambil sekali per request (dipakai warna, brand, dan favicon).
     */
    private static function line(): BusinessLine
    {
        $attributes = request()->attributes;
        if (! $attributes->has('panel_line')) {
            $attributes->set('panel_line', PanelLine::current());
        }

        return $attributes->get('panel_line');
    }
}
