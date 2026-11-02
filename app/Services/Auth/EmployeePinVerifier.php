<?php

namespace App\Services\Auth;

use App\Models\Employee;
use App\Models\LoginLog;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;

/**
 * Verifikasi kode + PIN karyawan, dipakai login portal dan konfirmasi petugas rekap.
 * - maks 5 gagal per (konteks, kode, IP) per 15 menit; login dan rekap punya kuota sendiri
 * - 30 gagal LOGIN untuk kode yang sama (dari IP mana pun) dalam 1 jam → akun dikunci 15 menit.
 *   Ambang sengaja tinggi agar orang luar sulit memblokir karyawan dengan menebak PIN dari banyak IP;
 *   PIN minimal 6 digit, jadi 30 tebakan/jam tetap tidak cukup untuk membobolnya.
 *   Salah ketik PIN rekan saat rekap tidak ikut dihitung, agar karyawan tidak terkunci karena rekannya.
 * - Pesan gagal selalu sama (kode tidak ada / PIN salah / PIN belum diatur / akun terkunci) agar tidak
 *   membocorkan kode yang ada. Pengecualian: akun nonaktif diberi tahu HANYA bila PIN-nya benar.
 * - Setiap kegagalan dicatat di login_logs dengan alasan ({konteks}_failed / _no_pin / _locked /
 *   _throttled / _inactive) dan tertaut ke karyawan (termasuk yang nonaktif) agar admin bisa menelusuri.
 */
class EmployeePinVerifier
{
    private const MAX_ATTEMPTS = 5;

    private const LOCK_AFTER = 30;

    private const WINDOW_SECONDS = 15 * 60;

    private const LOCK_WINDOW_SECONDS = 60 * 60;

    private const LOCK_MINUTES = 15;

    private const CONTEXTS = ['login', 'recap'];

    private const FAILED_MESSAGE = 'Kode karyawan atau PIN salah. Bila sudah benar, akun mungkin dikunci sementara: coba lagi 15 menit lagi atau hubungi admin.';

    /**
     * @return array{employee: ?Employee, error: ?string}
     */
    public function verify(string $code, string $pin, string $ip, string $context = 'login'): array
    {
        $code = Str::upper(trim($code));
        $throttleKey = self::throttleKey($context, $code, $ip);
        $employee = Employee::query()->where('code', $code)->first();

        if (RateLimiter::tooManyAttempts($throttleKey, self::MAX_ATTEMPTS)) {
            LoginLog::record("{$context}_throttled", $employee?->id, $code, 'employee');
            $minutes = (int) ceil(RateLimiter::availableIn($throttleKey) / 60);

            return $this->fail("Terlalu banyak percobaan gagal untuk {$code}. Coba lagi {$minutes} menit lagi.");
        }

        if ($employee?->isLocked()) {
            LoginLog::record("{$context}_locked", $employee->id, $code, 'employee');

            return $this->fail(self::FAILED_MESSAGE);
        }

        if (! $employee || $employee->pin === null || ! Hash::check($pin, $employee->pin)) {
            RateLimiter::hit($throttleKey, self::WINDOW_SECONDS);
            $event = $employee && $employee->pin === null ? "{$context}_no_pin" : "{$context}_failed";
            LoginLog::record($event, $employee?->id, $code, 'employee');

            if ($employee && $context === 'login' && RateLimiter::hit(self::lockKey($code), self::LOCK_WINDOW_SECONDS) >= self::LOCK_AFTER) {
                $employee->forceFill(['locked_until' => now()->addMinutes(self::LOCK_MINUTES)])->save();
                RateLimiter::clear(self::lockKey($code));
            }

            // Pesan sengaja sama untuk semua kegagalan (termasuk PIN belum diatur admin).
            return $this->fail(self::FAILED_MESSAGE);
        }

        RateLimiter::clear($throttleKey);

        if (! $employee->is_active) {
            // PIN benar → aman memberi tahu status nonaktif; orang yang menebak tidak pernah sampai sini.
            LoginLog::record("{$context}_inactive", $employee->id, $code, 'employee');

            return $this->fail("Akun {$code} sedang nonaktif. Hubungi admin untuk mengaktifkan kembali.");
        }

        RateLimiter::clear(self::lockKey($code));
        if ($employee->locked_until) {
            $employee->forceFill(['locked_until' => null])->save();
        }

        return ['employee' => $employee, 'error' => null];
    }

    /**
     * Buka semua blokir login karyawan: kunci akun (locked_until), hitungan kunci, dan kuota gagal
     * per IP. IP diambil dari log gagal dalam jendela kuota, karena kuota disimpan per (kode, IP).
     * Dipakai admin saat "Buka kunci login", "Atur PIN", dan approval ganti PIN.
     */
    public function clearFailures(Employee $employee): void
    {
        $code = Str::upper($employee->code);

        LoginLog::query()
            ->where('guard', 'employee')
            ->where('username', $code)
            ->where('created_at', '>=', now()->subSeconds(self::WINDOW_SECONDS))
            ->distinct()
            ->pluck('ip')
            ->each(function (?string $ip) use ($code): void {
                foreach (self::CONTEXTS as $context) {
                    RateLimiter::clear(self::throttleKey($context, $code, (string) $ip));
                }
            });

        RateLimiter::clear(self::lockKey($code));
        $employee->forceFill(['locked_until' => null])->save();
    }

    private static function throttleKey(string $context, string $code, string $ip): string
    {
        return $context === 'login' ? "employee-pin:{$code}|{$ip}" : "employee-pin-{$context}:{$code}|{$ip}";
    }

    private static function lockKey(string $code): string
    {
        return "employee-lock:{$code}";
    }

    /**
     * @return array{employee: null, error: string}
     */
    private function fail(string $message): array
    {
        return ['employee' => null, 'error' => $message];
    }
}
