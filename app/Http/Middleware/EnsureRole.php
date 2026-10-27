<?php

namespace App\Http\Middleware;

use App\Enums\UserRole;
use App\Models\LoginLog;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Pemakaian: ->middleware('role:outlet') atau 'role:admin' (akun tabel users).
 * Juga memutus sesi akun yang sudah dinonaktifkan admin.
 */
class EnsureRole
{
    public function handle(Request $request, Closure $next, string $role): Response
    {
        $user = $request->user();

        if (! $user || ! $user->is_active) {
            if ($user) {
                LoginLog::record('session_revoked', $user->id, $user->username);
            }
            Auth::guard('web')->logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return redirect()->route('login');
        }

        abort_unless($user->role === UserRole::from($role), 403);

        return $next($request);
    }
}
