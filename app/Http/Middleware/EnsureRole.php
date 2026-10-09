<?php

namespace App\Http\Middleware;

use App\Models\LoginLog;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/**
 * Pemakaian: ->middleware('role:outlet') atau 'role:admin'.
 * Juga memutus sesi akun yang sudah dinonaktifkan admin.
 */
class EnsureRole
{
    public function handle(Request $request, Closure $next, string $role)
    {
        $user = $request->user();

        if (! $user || ! $user->is_active) {
            if ($user) {
                LoginLog::record('session_revoked', $user->id, $user->username);
            }
            Auth::logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return redirect()->route('login');
        }

        abort_unless($user->role === $role, 403);

        return $next($request);
    }
}
