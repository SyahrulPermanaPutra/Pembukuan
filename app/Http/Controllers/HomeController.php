<?php

namespace App\Http\Controllers;

use App\Support\PortalDomains;
use Filament\Facades\Filament;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

/**
 * Titik masuk "/": arahkan ke halaman utama sesuai akun yang sedang login.
 * Di alamat utama (deganndhul.com) tamu melihat website publik.
 */
class HomeController extends Controller
{
    public function __invoke(): RedirectResponse|View
    {
        // Domain portal karyawan: langsung ke portal karyawan.
        if (PortalDomains::current() === PortalDomains::KARYAWAN) {
            return redirect()->route(Auth::guard('employee')->check() ? 'karyawan.home' : 'karyawan.login');
        }

        if (Auth::guard('web')->check()) {
            return redirect()->to(Filament::getPanel('admin')->getUrl());
        }

        if (Auth::guard('employee')->check()) {
            return redirect()->route('karyawan.home');
        }

        if (PortalDomains::servesWebsite()) {
            return app(WebsiteController::class)->home();
        }

        return redirect()->route('login');
    }
}
