<?php

namespace App\Http\Middleware;

use App\Models\LoginLog;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Sesi tablet outlet boleh panjang (SESSION_LIFETIME), tetapi sesi admin
 * otomatis berakhir bila tidak aktif lebih dari auth.admin_idle_minutes.
 */
class AdminIdleTimeout
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user?->isAdmin()) {
            $limit = config('auth.admin_idle_minutes') * 60;
            $last = $request->session()->get('last_activity', time());

            if (time() - $last > $limit) {
                LoginLog::record('session_expired', $user->id, $user->username);
                Auth::guard('web')->logout();
                $request->session()->invalidate();
                $request->session()->regenerateToken();

                return redirect()->route('login')->withErrors(['username' => 'Sesi berakhir karena tidak aktif. Silakan masuk lagi.']);
            }

            $request->session()->put('last_activity', time());
        }

        return $next($request);
    }
}
