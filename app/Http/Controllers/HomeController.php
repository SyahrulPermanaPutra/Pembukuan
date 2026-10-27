<?php

namespace App\Http\Controllers;

use App\Support\PortalDomains;
use Filament\Facades\Filament;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Auth;

/**
 * Titik masuk "/": arahkan ke halaman utama sesuai akun yang sedang login.
 */
class HomeController extends Controller
{
    public function __invoke(): RedirectResponse
    {
        // Domain portal karyawan: langsung ke portal karyawan.
        if (PortalDomains::current() === PortalDomains::KARYAWAN) {
            return redirect()->route(Auth::guard('employee')->check() ? 'karyawan.home' : 'karyawan.login');
        }

        if ($user = Auth::guard('web')->user()) {
            return $user->isAdmin()
                ? redirect()->to(Filament::getPanel('admin')->getUrl())
                : redirect()->route('input');
        }

        if (Auth::guard('employee')->check()) {
            return redirect()->route('karyawan.home');
        }

        return redirect()->route('login');
    }
}
