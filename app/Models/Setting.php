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

    /** Bagian upah per shift yang merupakan uang makan/transport (sisanya gaji). Bawaan Rp15.000. */
    public const MEAL_ALLOWANCE_PER_SHIFT = 'payroll.meal_allowance_per_shift';

    /** Absen aplikasi baru dihitung telat mulai tanggal ini (Y-m-d); sebelumnya hanya telat manual. Kosong = semua. */
    public const LATE_FROM_ATTENDANCE_SINCE = 'payroll.late_from_attendance_since';

    /** Upah lembur dadakan per jam (disetujui owner), dibayar per menit. Kosong = Rp0 sampai owner mengisinya. */
    public const OVERTIME_RATE_PER_HOUR = 'payroll.overtime_rate_per_hour';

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

    /**
     * Kuota libur per hari satu lini bisnis (lini bawaan memakai key lama, lini lain key + ".kode").
     */
    public static function leaveQuotaPerDay(?BusinessLine $line = null): ?int
    {
        $value = (int) static::get(self::leaveQuotaKey($line));

        return $value > 0 ? $value : null;
    }

    public static function leaveQuotaKey(?BusinessLine $line = null): string
    {
        return $line === null || $line->isDefault() ? self::LEAVE_QUOTA_PER_DAY : self::LEAVE_QUOTA_PER_DAY.'.'.$line->code;
    }

    public static function mealAllowancePerShift(): int
    {
        return (int) static::get(self::MEAL_ALLOWANCE_PER_SHIFT, '15000');
    }

    public static function overtimeRatePerHour(): int
    {
        return (int) static::get(self::OVERTIME_RATE_PER_HOUR, '0');
    }

    public static function lateFromAttendanceSince(): ?string
    {
        return static::get(self::LATE_FROM_ATTENDANCE_SINCE) ?: null;
    }
}
