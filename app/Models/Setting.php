<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Pengaturan key-value yang bisa diubah admin dari panel (bukan dari .env).
 */
class Setting extends Model
{
    /** Kuota maksimum karyawan libur per hari (kosong = tidak dibatasi). */
    public const LEAVE_QUOTA_PER_DAY = 'jadwal.leave_quota_per_day';

    /** '1' = potongan telat mengurangi gaji; selain itu hanya informasi di rekap & slip (bawaan). */
    public const LATE_PENALTY_DEDUCTS = 'payroll.late_penalty_deducts';

    /** Bagian upah per shift yang merupakan uang makan/transport (sisanya gaji). Bawaan Rp15.000. */
    public const MEAL_ALLOWANCE_PER_SHIFT = 'payroll.meal_allowance_per_shift';

    protected $primaryKey = 'key';

    public $incrementing = false;

    protected $keyType = 'string';

    protected $fillable = ['key', 'value'];

    public static function get(string $key, ?string $default = null): ?string
    {
        return static::find($key)?->value ?? $default;
    }

    public static function put(string $key, ?string $value): void
    {
        static::updateOrCreate(['key' => $key], ['value' => $value]);
    }

    public static function leaveQuotaPerDay(): ?int
    {
        $value = (int) static::get(self::LEAVE_QUOTA_PER_DAY);

        return $value > 0 ? $value : null;
    }

    public static function mealAllowancePerShift(): int
    {
        return (int) static::get(self::MEAL_ALLOWANCE_PER_SHIFT, '15000');
    }

    public static function latePenaltyDeducts(): bool
    {
        return static::get(self::LATE_PENALTY_DEDUCTS) === '1';
    }
}
