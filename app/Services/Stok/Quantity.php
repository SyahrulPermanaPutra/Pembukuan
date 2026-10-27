<?php

namespace App\Services\Stok;

/**
 * Format jumlah stok gaya Indonesia: desimal hanya bila perlu (12 · 1,5 · -0,25).
 */
final class Quantity
{
    public static function format(float|int|null $value): string
    {
        $value = round((float) $value, 2);
        $decimals = fmod(abs($value), 1) == 0 ? 0 : (fmod(abs($value) * 10, 1) == 0 ? 1 : 2);

        return number_format($value, $decimals, ',', '.');
    }

    public static function signed(float|int|null $value): string
    {
        return ($value > 0 ? '+' : '').self::format($value);
    }
}
