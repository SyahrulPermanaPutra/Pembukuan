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

    /**
     * Apakah tanggal ini sudah boleh dilihat karyawan menurut pengaturan visibilitas bulannya.
     */
    public function allows(string $date): bool
    {
        return match ($this->mode) {
            VisibilityMode::Full => true,
            VisibilityMode::Hidden => false,
            VisibilityMode::Range => $this->date_from !== null && $this->date_to !== null
                && $date >= $this->date_from->toDateString() && $date <= $this->date_to->toDateString(),
        };
    }
}
