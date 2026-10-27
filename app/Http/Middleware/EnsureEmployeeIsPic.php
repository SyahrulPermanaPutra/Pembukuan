<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Halaman "Jadwal Tim" hanya untuk karyawan yang ditandai PIC outlet.
 */
class EnsureEmployeeIsPic
{
    public function handle(Request $request, Closure $next): Response
    {
        if (! Auth::guard('employee')->user()?->is_pic) {
            return redirect()->route('karyawan.home')
                ->with('error', 'Halaman ini hanya untuk PIC outlet. Hubungi admin kalau kamu seharusnya punya akses.');
        }

        return $next($request);
    }
}
