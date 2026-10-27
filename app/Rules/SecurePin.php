<?php

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * PIN karyawan: 6-12 digit angka, bukan pola yang mudah ditebak.
 */
class SecurePin implements ValidationRule
{
    private const WEAK = [
        '123456', '654321', '111111', '000000', '123123', '121212', '112233', '123321',
        '1234567', '12345678', '123456789', '987654321',
    ];

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        $pin = (string) $value;

        $message = match (true) {
            ! ctype_digit($pin) => 'PIN hanya boleh berisi angka.',
            strlen($pin) < 6 => 'PIN minimal 6 digit.',
            strlen($pin) > 12 => 'PIN maksimal 12 digit.',
            count(array_unique(str_split($pin))) === 1 => 'PIN tidak boleh semua angka sama.',
            in_array($pin, self::WEAK, true),
            str_contains('01234567890', $pin),
            str_contains('09876543210', $pin) => 'PIN terlalu mudah ditebak. Pilih kombinasi lain.',
            default => null,
        };

        if ($message) {
            $fail($message);
        }
    }
}
