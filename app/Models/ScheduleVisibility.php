<?php

namespace App\Models;

use App\Casts\DateOnly;
use App\Enums\VisibilityMode;
use Illuminate\Database\Eloquent\Model;

/**
 * Pengaturan publikasi jadwal satu bulan ke karyawan. Bulan tanpa baris = terlihat penuh.
 */
class ScheduleVisibility extends Model
{
    protected $fillable = ['year', 'month', 'mode', 'date_from', 'date_to', 'updated_by'];

    protected function casts(): array
    {
        return [
            'mode' => VisibilityMode::class,
            'date_from' => DateOnly::class,
            'date_to' => DateOnly::class,
        ];
    }

    public static function forMonth(int $year, int $month): self
    {
        return static::firstWhere(['year' => $year, 'month' => $month])
            ?? new static(['year' => $year, 'month' => $month, 'mode' => VisibilityMode::Full]);
    }
}
