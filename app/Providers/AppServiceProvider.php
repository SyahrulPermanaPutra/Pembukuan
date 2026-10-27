<?php

namespace App\Providers;

use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Middleware\TrustProxies;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        $this->configureTrustedProxies();
        $this->configureRateLimiting();
    }

    /**
     * TRUSTED_PROXIES di .env: kosong = tidak ada proxy (hosting biasa), "*" = percayai proxy
     * di depan server (mis. Cloudflare), atau daftar IP/CIDR dipisah koma.
     * Tanpa ini, di belakang proxy semua pengunjung terbaca ber-IP sama dan berbagi rate limit.
     */
    private function configureTrustedProxies(): void
    {
        $proxies = trim((string) config('app.trusted_proxies'));

        if ($proxies !== '') {
            TrustProxies::at($proxies === '*' ? '*' : array_values(array_filter(array_map('trim', explode(',', $proxies)))));
        }
    }

    /**
     * Rate limit bernama. Tiap limiter punya penghitung sendiri (kunci = nama limiter + pelaku),
     * jadi kuota satu fitur tidak terpakai oleh fitur lain. Pelaku yang login dihitung per akun,
     * bukan per IP, karena beberapa HP/tablet di satu outlet bisa berbagi IP Wi-Fi yang sama.
     */
    private function configureRateLimiting(): void
    {
        // Halaman login: per IP. Kegagalan per akun dibatasi lagi di LoginController / EmployeePinVerifier.
        RateLimiter::for('login', fn (Request $request) => Limit::perMinute(30)->by('ip:'.$request->ip())
            ->response(fn () => back()
                ->withErrors(['username' => 'Terlalu banyak percobaan masuk dari jaringan ini. Coba lagi sebentar.'])
                ->onlyInput('username')));

        RateLimiter::for('karyawan-login', fn (Request $request) => Limit::perMinute(30)->by('ip:'.$request->ip())
            ->response(fn () => back()
                ->withErrors(['code' => 'Terlalu banyak percobaan masuk dari jaringan ini. Coba lagi sebentar.'])
                ->onlyInput('code')));

        // Seluruh portal karyawan (termasuk buka halaman): rem untuk skrip/klik beruntun.
        $this->forActor('karyawan', 120);

        // Aksi tulis di portal karyawan & tablet.
        $this->forActor('shift-request', 30);
        $this->forActor('shift-change', 10);
        $this->forActor('recap', 20);
        $this->forActor('stock', 30);
        $this->forActor('stock-transfer', 20);
        $this->forActor('stock-count', 10);
        $this->forActor('pin-change', 5);
        $this->forActor('kasir-input', 30);
    }

    private function forActor(string $name, int $perMinute): void
    {
        RateLimiter::for($name, fn (Request $request) => Limit::perMinute($perMinute)
            ->by(self::actorKey($request))
            ->response(fn () => back()->with('error', 'Terlalu banyak permintaan dalam waktu singkat. Tunggu sebentar lalu coba lagi.')));
    }

    /**
     * Akun yang sedang login (guard + id, agar karyawan #1 dan user #1 tidak berbagi kuota); tamu per IP.
     */
    private static function actorKey(Request $request): string
    {
        if ($employee = $request->user('employee')) {
            return 'employee:'.$employee->getAuthIdentifier();
        }

        if ($user = $request->user('web')) {
            return 'user:'.$user->getAuthIdentifier();
        }

        return 'ip:'.$request->ip();
    }
}
