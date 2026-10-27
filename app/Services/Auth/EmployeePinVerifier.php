<?php

namespace App\Services\Auth;

use App\Models\Employee;
use App\Models\LoginLog;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;

/**
 * Verifikasi kode + PIN karyawan, dipakai login portal dan konfirmasi petugas rekap.
 * - maks 5 gagal per (kode, IP) per 15 menit
 * - 10 gagal untuk kode yang sama (dari IP mana pun) → akun dikunci 30 menit
 */
class EmployeePinVerifier
{
    private const MAX_ATTEMPTS = 5;

    private const LOCK_AFTER = 10;

    private const WINDOW_SECONDS = 15 * 60;

    private const LOCK_MINUTES = 30;

    /**
     * @return array{employee: ?Employee, error: ?string}
     */
    public function verify(string $code, string $pin, string $ip, string $context = 'login'): array
    {
        $code = Str::upper(trim($code));
        $throttleKey = "employee-pin:{$code}|{$ip}";
        $lockKey = "employee-lock:{$code}";

        if (RateLimiter::tooManyAttempts($throttleKey, self::MAX_ATTEMPTS)) {
            $minutes = (int) ceil(RateLimiter::availableIn($throttleKey) / 60);

            return $this->fail("Terlalu banyak percobaan gagal untuk {$code}. Coba lagi {$minutes} menit lagi.");
        }

        $employee = Employee::query()->active()->where('code', $code)->first();

        if ($employee?->isLocked()) {
            LoginLog::record("{$context}_locked", $employee->id, $code, 'employee');

            return $this->fail("Akun {$code} terkunci sementara karena percobaan gagal berulang. Hubungi admin.");
        }

        if (! $employee || $employee->pin === null || ! Hash::check($pin, $employee->pin)) {
            RateLimiter::hit($throttleKey, self::WINDOW_SECONDS);
            LoginLog::record("{$context}_failed", $employee?->id, $code, 'employee');

            if ($employee && RateLimiter::hit($lockKey, self::WINDOW_SECONDS) >= self::LOCK_AFTER) {
                $employee->forceFill(['locked_until' => now()->addMinutes(self::LOCK_MINUTES)])->save();
                RateLimiter::clear($lockKey);
            }

            // Pesan sengaja sama untuk semua kegagalan (termasuk PIN belum diatur admin).
            return $this->fail("Kode karyawan atau PIN salah ({$code}).");
        }

        RateLimiter::clear($throttleKey);
        RateLimiter::clear($lockKey);
        if ($employee->locked_until) {
            $employee->forceFill(['locked_until' => null])->save();
        }

        return ['employee' => $employee, 'error' => null];
    }

    /**
     * @return array{employee: null, error: string}
     */
    private function fail(string $message): array
    {
        return ['employee' => null, 'error' => $message];
    }
}
