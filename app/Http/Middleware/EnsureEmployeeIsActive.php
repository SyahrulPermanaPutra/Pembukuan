<?php

namespace App\Http\Middleware;

use App\Models\LoginLog;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Memutus sesi karyawan yang sudah dinonaktifkan admin (berlaku segera, tanpa menunggu sesi habis).
 */
class EnsureEmployeeIsActive
{
    public function handle(Request $request, Closure $next): Response
    {
        $employee = Auth::guard('employee')->user();

        if ($employee && ! $employee->is_active) {
            LoginLog::record('session_revoked', $employee->id, $employee->code, 'employee');
            Auth::guard('employee')->logout();
            $request->session()->regenerateToken();

            return redirect()->route('karyawan.login')
                ->withErrors(['code' => 'Sesi berakhir karena akun tidak aktif lagi.']);
        }

        return $next($request);
    }
}
