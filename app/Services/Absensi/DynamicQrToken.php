<?php

namespace App\Services\Absensi;

use App\Models\Outlet;
use Carbon\CarbonInterface;

/**
 * Token QR yang berganti setiap N detik per outlet (HMAC, tanpa tabel).
 * Format: "A1.{outlet_id}.{window}.{signature}".
 * Foto/screenshot QR cepat kedaluwarsa, dan tiap window hanya bisa dipakai sekali
 * per karyawan (unique index di attendances).
 */
class DynamicQrToken
{
    private const VERSION = 'A1';

    public function __construct(
        private string $secret,
        private int $rotationSeconds,
        private int $graceWindows,
    ) {}

    public static function fromConfig(): self
    {
        $secret = config('absensi.qr_secret') ?: hash_hmac('sha256', 'absensi-qr', (string) config('app.key'));

        return new self($secret, max(5, (int) config('absensi.qr_rotation_seconds')), max(0, (int) config('absensi.qr_grace_windows')));
    }

    public function windowAt(CarbonInterface $time): int
    {
        return intdiv($time->getTimestamp(), $this->rotationSeconds);
    }

    public function issue(Outlet $outlet, CarbonInterface $time): string
    {
        $window = $this->windowAt($time);

        return implode('.', [self::VERSION, $outlet->id, $window, $this->sign($outlet->id, $window)]);
    }

    /**
     * Detik tersisa sampai QR berganti (untuk hitung mundur di layar tablet).
     */
    public function secondsRemaining(CarbonInterface $time): int
    {
        return $this->rotationSeconds - ($time->getTimestamp() % $this->rotationSeconds);
    }

    /**
     * @return array{outlet_id: int, window: int}|null null bila token palsu atau kedaluwarsa
     */
    public function verify(string $token, CarbonInterface $time): ?array
    {
        $parts = explode('.', $token);
        if (count($parts) !== 4 || $parts[0] !== self::VERSION || ! ctype_digit($parts[1]) || ! ctype_digit($parts[2])) {
            return null;
        }

        [, $outletId, $window, $signature] = $parts;
        $outletId = (int) $outletId;
        $window = (int) $window;
        $current = $this->windowAt($time);

        if ($window > $current || $window < $current - $this->graceWindows) {
            return null;
        }

        return hash_equals($this->sign($outletId, $window), $signature)
            ? ['outlet_id' => $outletId, 'window' => $window]
            : null;
    }

    private function sign(int $outletId, int $window): string
    {
        return substr(hash_hmac('sha256', "{$outletId}|{$window}", $this->secret), 0, 20);
    }
}
