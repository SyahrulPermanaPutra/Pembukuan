<?php

use App\Http\Middleware\EnsureEmployeeIsActive;
use App\Http\Middleware\EnsureEmployeeIsPic;
use App\Http\Middleware\EnsureRole;
use App\Http\Middleware\SecurityHeaders;
use App\Support\PortalDomains;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
        then: function () {
            // Satu file route per modul. Admin semua modul ada di panel Filament.
            // Bila KASIR_DOMAIN / KARYAWAN_DOMAIN diisi, route modul itu hanya ada di domain tersebut.
            foreach (['kasir' => PortalDomains::KASIR, 'karyawan' => PortalDomains::KARYAWAN] as $file => $portal) {
                $group = Route::middleware('web');
                if ($domain = PortalDomains::domain($portal)) {
                    $group->domain($domain);
                }
                $group->group(base_path("routes/{$file}.php"));
            }
        },
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->alias([
            'role' => EnsureRole::class,
            'employee.active' => EnsureEmployeeIsActive::class,
            'employee.pic' => EnsureEmployeeIsPic::class,
        ]);
        $middleware->web(append: [
            SecurityHeaders::class,
        ]);

        // Tamu di portal karyawan diarahkan ke login kode + PIN, selain itu ke login username.
        $middleware->redirectGuestsTo(fn (Request $request) => $request->is('karyawan', 'karyawan/*')
            ? route('karyawan.login')
            : route('login'));
        $middleware->redirectUsersTo(fn (Request $request) => $request->is('karyawan', 'karyawan/*')
            ? route('karyawan.home')
            : route('home'));

        // Proxy/Cloudflare: atur TRUSTED_PROXIES di .env (dibaca di AppServiceProvider).
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );
    })->create();
