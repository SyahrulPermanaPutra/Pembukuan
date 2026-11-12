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
 * Klien baca-saja untuk backoffice XenPOS. XenPOS tidak punya API publik: token Bearer untuk
 * `/api/v1/...` hanya tertulis di HTML dashboard setelah login. Maka klien ini:
 * login (email + password) → buka dashboard → pilih bisnis bila diminta → ambil `const token = "..."`.
 * Token disimpan di cache (`token_ttl_minutes`); bila API membalas 401, login ulang sekali.
 * Kredensial di config('services.xenpos'), tidak pernah dicatat ke log.
 */
class XenPosClient
{
    private const TOKEN_CACHE_KEY = 'xenpos.token';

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
        $fetch = fn (string $token) => $this->http()->withToken($token)->acceptJson()
            ->get("/api/v1/transaction/outlet/{$posOutletId}/", ['from' => $from, 'end' => $end]);

        $response = $this->send(fn () => $fetch($this->token()));
        if ($response->status() === 401) {
            Cache::forget(self::TOKEN_CACHE_KEY);
            $response = $this->send(fn () => $fetch($this->token()));
        }
        if (! $response->successful() || ! is_array($response->json('data.transactions'))) {
            Log::warning('XenPOS: gagal mengambil transaksi', ['status' => $response->status(), 'outlet' => $posOutletId]);

            throw new PosUnavailableException("POS membalas status {$response->status()}.");
        }

        return array_values($response->json('data.transactions'));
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
        try {
            return $request();
        } catch (ConnectionException $e) {
            Log::warning('XenPOS: tidak bisa dihubungi', ['error' => $e->getMessage()]);

            throw new PosUnavailableException('POS tidak bisa dihubungi. Coba lagi nanti.', previous: $e);
        }
    }
}
