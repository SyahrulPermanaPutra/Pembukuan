<?php

namespace App\Http\Middleware;

use App\Support\PortalDomains;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Bila domain portal diatur (KARYAWAN_DOMAIN / domain portal lini bisnis), route portal karyawan
 * hanya ada di domain-domain itu (404 di domain admin & alamat utama). Pengganti Route::domain()
 * karena portal karyawan kini bisa punya beberapa domain (satu per lini bisnis).
 */
class KaryawanPortalOnly
{
    public function handle(Request $request, Closure $next): Response
    {
        abort_if(PortalDomains::enabled() && PortalDomains::current($request) !== PortalDomains::KARYAWAN, 404);

        return $next($request);
    }
}
