<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\LoginLog;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;

class LoginController extends Controller
{
    public function show()
    {
        return view('login');
    }

    public function login(Request $request)
    {
        $data = $request->validate([
            'username' => ['required', 'string', 'max:100'],
            'password' => ['required', 'string', 'max:200'],
        ]);

        $key = Str::lower($data['username']) . '|' . $request->ip();

        if (RateLimiter::tooManyAttempts($key, 5)) {
            $wait = RateLimiter::availableIn($key);
            return back()->withErrors(['username' => "Terlalu banyak percobaan. Coba lagi dalam {$wait} detik."]);
        }

        $ok = Auth::attempt([
            'username'  => $data['username'],
            'password'  => $data['password'],
            'is_active' => true,
        ]);

        if (! $ok) {
            RateLimiter::hit($key, 300);
            LoginLog::record('login_failed', null, $data['username']);

            // Pesan sengaja sama untuk semua kegagalan (tidak membocorkan akun mana yang ada)
            return back()->withErrors(['username' => 'Username atau password salah.'])->onlyInput('username');
        }

        RateLimiter::clear($key);
        $request->session()->regenerate(); // cegah session fixation
        $request->session()->put('last_activity', time());

        $user = Auth::user();
        LoginLog::record('login_success', $user->id, $user->username);

        return $user->role === 'admin'
            ? redirect()->intended(url('/Rahasia'))
            : redirect()->route('input');
    }

    public function logout(Request $request)
    {
        $user = Auth::user();
        if ($user) {
            LoginLog::record('logout', $user->id, $user->username);
        }

        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login');
    }
}
