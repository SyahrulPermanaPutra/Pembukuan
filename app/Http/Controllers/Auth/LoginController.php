<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\LoginLog;
use App\Support\PortalDomains;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\View\View;

/**
 * Login akun username/password (admin & tablet outlet).
 * Karyawan login lewat EmployeeLoginController (kode + PIN).
 */
class LoginController extends Controller
{
    /** Gagal per (username, IP) sebelum ditahan 5 menit. */
    private const MAX_ATTEMPTS_PER_IP = 5;

    /** Gagal per username dari IP mana pun (tebak password terdistribusi) sebelum ditahan 15 menit. */
    private const MAX_ATTEMPTS_PER_USERNAME = 20;

    public function show(): View
    {
        return view('auth.login');
    }

    public function login(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'username' => ['required', 'string', 'max:100'],
            'password' => ['required', 'string', 'max:200'],
        ]);

        $username = Str::lower($data['username']);
        $key = 'login:'.$username.'|'.$request->ip();
        $usernameKey = 'login-user:'.$username;

        foreach ([[$key, self::MAX_ATTEMPTS_PER_IP], [$usernameKey, self::MAX_ATTEMPTS_PER_USERNAME]] as [$limitKey, $max]) {
            if (RateLimiter::tooManyAttempts($limitKey, $max)) {
                $wait = RateLimiter::availableIn($limitKey);

                return back()->withErrors(['username' => "Terlalu banyak percobaan. Coba lagi dalam {$wait} detik."])->onlyInput('username');
            }
        }

        $ok = Auth::guard('web')->attempt([
            'username' => $data['username'],
            'password' => $data['password'],
            'is_active' => true,
        ]);

        if (! $ok) {
            RateLimiter::hit($key, 300);
            RateLimiter::hit($usernameKey, 900);
            LoginLog::record('login_failed', null, $data['username']);

            // Pesan sengaja sama untuk semua kegagalan (tidak membocorkan akun mana yang ada)
            return back()->withErrors(['username' => 'Username atau password salah.'])->onlyInput('username');
        }

        // Bila portal dipisah per domain: admin hanya di domain admin, tablet hanya di domain kasir.
        $user = Auth::guard('web')->user();
        // Tablet outlet dimatikan (rekap lewat HP karyawan) → akun outlet tidak bisa masuk.
        if (! PortalDomains::allowsUser($user, $request) || ($user->isOutletDevice() && ! config('kasir.tablet_enabled'))) {
            Auth::guard('web')->logout();
            RateLimiter::hit($key, 300);
            LoginLog::record('login_failed', $user->id, $user->username);

            return back()->withErrors(['username' => 'Akun ini tidak bisa masuk lewat alamat ini.'])->onlyInput('username');
        }

        RateLimiter::clear($key);
        RateLimiter::clear($usernameKey);
        $request->session()->regenerate(); // cegah session fixation
        $request->session()->put('last_activity', time());

        LoginLog::record('login_success', $user->id, $user->username);

        return $user->isAdmin()
            ? redirect()->intended(route('home'))
            : redirect()->route('input');
    }

    public function logout(Request $request): RedirectResponse
    {
        $user = Auth::guard('web')->user();
        if ($user) {
            LoginLog::record('logout', $user->id, $user->username);
        }

        Auth::guard('web')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login');
    }
}
