<?php

namespace App\Http\Middleware;

use App\Models\LoginLog;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/**
 * Sesi tablet outlet boleh panjang (SESSION_LIFETIME), tetapi sesi admin
 * otomatis berakhir bila tidak aktif lebih dari ADMIN_IDLE_MINUTES.
 */
class AdminIdleTimeout
{
    public function handle(Request $request, Closure $next)
    {
        $user = $request->user();

        if ($user && $user->role === 'admin') {
            $limit = (int) env('ADMIN_IDLE_MINUTES', 60) * 60;
            $last  = $request->session()->get('last_activity', time());

            if (time() - $last > $limit) {
                LoginLog::record('session_expired', $user->id, $user->username);
                Auth::logout();
                $request->session()->invalidate();
                $request->session()->regenerateToken();

                return redirect()->route('login')->withErrors(['username' => 'Sesi berakhir karena tidak aktif. Silakan masuk lagi.']);
            }

            $request->session()->put('last_activity', time());
        }

        return $next($request);
    }
}
