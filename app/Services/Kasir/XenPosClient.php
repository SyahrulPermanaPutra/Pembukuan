<?php

namespace App\Services\Kasir;

use App\Exceptions\PosUnavailableException;
use GuzzleHttp\Cookie\CookieJar;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Klien backoffice XenPOS. XenPOS tidak punya API publik: token Bearer untuk
 * `/api/v1/...` hanya tertulis di HTML dashboard setelah login. Maka klien ini:
 * login (email + password) → buka dashboard → pilih bisnis bila diminta → ambil `const token = "..."`.
 * Token disimpan di cache (`token_ttl_minutes`); bila API membalas 401, login ulang sekali.
 * Kredensial di config('services.xenpos'), tidak pernah dicatat ke log.
 *
 * Pemutus sirkuit: bila POS tidak bisa dihubungi (timeout/koneksi gagal), semua panggilan POS berikutnya
 * langsung gagal selama DOWN_SECONDS, tanpa menunggu timeout lagi. Tanpa ini, saat POS lambat/mati
 * setiap halaman yang membaca POS menahan satu proses PHP sampai timeout, dan di hosting bersama proses
 * yang tertahan itu ikut membuat admin.deganndhul.com dan domain lain lag.
 *
 * Semua method baca-saja, kecuali endShift(): menutup shift POS (endpoint yang sama dengan
 * aplikasi kasir Xen POS v1.3.115: POST /api/v1/shift/end, form shift_id + actual_ending_cash).
 */
class XenPosClient
{
    private const TOKEN_CACHE_KEY = 'xenpos.token';

    private const DOWN_CACHE_KEY = 'xenpos.down';

    private const DOWN_SECONDS = 60;

    public static function isConfigured(): bool
    {
        return filled(config('services.xenpos.email')) && filled(config('services.xenpos.password'));
    }

    /**
     * Transaksi satu outlet POS pada rentang tanggal (format Y-m-d, inklusif).
     *
     * @return list<array<string, mixed>>
     *
     * @throws PosUnavailableException
     */
    public function transactions(int $posOutletId, string $from, string $end): array
    {
        $response = $this->api(fn (PendingRequest $http) => $http->get("/api/v1/transaction/outlet/{$posOutletId}/", ['from' => $from, 'end' => $end]));

        return array_values($this->jsonList($response, 'data.transactions', 'mengambil transaksi', ['outlet' => $posOutletId]));
    }

    /**
     * Semua bisnis + outletnya yang bisa dilihat akun POS.
     *
     * @return list<array{business_id: int, business_name: string, outlets: list<array<string, mixed>>}>
     *
     * @throws PosUnavailableException
     */
    public function businesses(): array
    {
        return array_values($this->jsonList($this->api(fn (PendingRequest $http) => $http->get('/api/v1/business')), 'data.business', 'mengambil daftar bisnis'));
    }

    /**
     * Riwayat shift satu outlet POS, terbaru dulu.
     *
     * @return list<array<string, mixed>>
     *
     * @throws PosUnavailableException
     */
    public function shiftHistory(int $posOutletId, int $page = 1, int $limit = 100): array
    {
        $response = $this->api(fn (PendingRequest $http) => $http->get("/api/v1/shift/history/{$posOutletId}", ['page' => $page, 'limit' => $limit]));

        return array_values($this->jsonList($response, 'data.shift', 'mengambil riwayat shift', ['outlet' => $posOutletId]));
    }

    /**
     * Detail satu shift POS (bagian `shift` saja: end_date, cashiers, outlet).
     *
     * @return array<string, mixed>
     *
     * @throws PosUnavailableException
     */
    public function shift(string $shiftId): array
    {
        return $this->jsonList($this->api(fn (PendingRequest $http) => $http->get('/api/v1/shift/data/'.rawurlencode($shiftId))), 'data.shift', 'mengambil detail shift');
    }

    /**
     * Tutup shift POS. Jam selesai diisi server (waktu saat ini), sama seperti tombol End Shift di aplikasi kasir.
     *
     * @throws PosUnavailableException
     */
    public function endShift(string $shiftId, int $actualEndingCash): void
    {
        $response = $this->api(fn (PendingRequest $http) => $http->asForm()->post('/api/v1/shift/end', [
            'shift_id' => $shiftId,
            'actual_ending_cash' => $actualEndingCash,
        ]));
        if (! $response->successful()) {
            Log::warning('XenPOS: gagal menutup shift', ['status' => $response->status(), 'shift' => $shiftId]);
            $message = is_string($response->json('message')) ? ': '.$response->json('message') : '.';

            throw new PosUnavailableException("POS menolak menutup shift (status {$response->status()}){$message}");
        }
    }

    /**
     * Panggil API dengan token; login ulang sekali bila token ditolak (401).
     *
     * @param  callable(PendingRequest): Response  $request
     *
     * @throws PosUnavailableException
     */
    private function api(callable $request): Response
    {
        $call = fn () => $request($this->http()->withToken($this->token())->acceptJson());
        $response = $this->send($call);
        if ($response->status() === 401) {
            Cache::forget(self::TOKEN_CACHE_KEY);
            $response = $this->send($call);
        }

        return $response;
    }

    /**
     * @param  array<string, mixed>  $context
     * @return array<mixed>
     *
     * @throws PosUnavailableException
     */
    private function jsonList(Response $response, string $key, string $what, array $context = []): array
    {
        if (! $response->successful() || ! is_array($response->json($key))) {
            Log::warning("XenPOS: gagal {$what}", ['status' => $response->status()] + $context);

            throw new PosUnavailableException("POS membalas status {$response->status()}.");
        }

        return $response->json($key);
    }

    /**
     * @throws PosUnavailableException
     */
    private function token(): string
    {
        if (! self::isConfigured()) {
            throw new PosUnavailableException('Akun POS belum diatur (XENPOS_EMAIL / XENPOS_PASSWORD).');
        }

        return Cache::remember(self::TOKEN_CACHE_KEY, now()->addMinutes((int) config('services.xenpos.token_ttl_minutes')), fn () => $this->login());
    }

    /**
     * @throws PosUnavailableException
     */
    private function login(): string
    {
        $http = $this->http()->withOptions(['cookies' => new CookieJar]);

        $this->send(fn () => $http->asForm()->post('/backoffice/auth/signin', [
            'email' => config('services.xenpos.email'),
            'password' => config('services.xenpos.password'),
        ]));
        $page = $this->send(fn () => $http->get('/backoffice/'))->body();

        if ($this->extractToken($page) === null && str_contains($page, 'name="business_id"')) {
            $businessId = config('services.xenpos.business_id')
                ?: (preg_match('/<select[^>]*name="business_id"[^>]*>.*?<option[^>]*value="(\d+)"/s', $page, $m) ? $m[1] : null);
            $this->send(fn () => $http->asForm()->post('/backoffice/choose-business', ['business_id' => $businessId]));
            $page = $this->send(fn () => $http->get('/backoffice/'))->body();
        }

        $token = $this->extractToken($page);
        if ($token === null) {
            Log::warning('XenPOS: login gagal, token tidak ditemukan di dashboard');

            throw new PosUnavailableException(str_contains($page, 'name="password"')
                ? 'Login POS gagal. Cek XENPOS_EMAIL / XENPOS_PASSWORD.'
                : 'Token POS tidak ditemukan. Tampilan backoffice mungkin berubah.');
        }

        return $token;
    }

    private function extractToken(string $html): ?string
    {
        return preg_match('/const\s+token\s*=\s*["\']([A-Za-z0-9._-]{20,})["\']/', $html, $m) ? $m[1] : null;
    }

    private function http(): PendingRequest
    {
        return Http::baseUrl(rtrim((string) config('services.xenpos.base_url'), '/'))
            ->connectTimeout(min(5, (int) config('services.xenpos.timeout')))
            ->timeout((int) config('services.xenpos.timeout'))
            ->withUserAgent('KasirAman/1.0');
    }

    /**
     * @param  callable(): Response  $request
     *
     * @throws PosUnavailableException
     */
    private function send(callable $request): Response
    {
        if (Cache::has(self::DOWN_CACHE_KEY)) {
            throw new PosUnavailableException('POS tidak bisa dihubungi. Coba lagi sebentar lagi.');
        }

        try {
            return $request();
        } catch (ConnectionException $e) {
            Cache::put(self::DOWN_CACHE_KEY, true, self::DOWN_SECONDS);
            Log::warning('XenPOS: tidak bisa dihubungi', ['error' => $e->getMessage()]);

            throw new PosUnavailableException('POS tidak bisa dihubungi. Coba lagi nanti.', previous: $e);
        }
    }
}
