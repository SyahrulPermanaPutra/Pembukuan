<?php

namespace App\Models;

use App\Casts\DateOnly;
use App\Enums\VisibilityMode;
use Illuminate\Database\Eloquent\Model;

/**
 * Pengaturan publikasi jadwal satu bulan ke karyawan, per lini bisnis. Bulan tanpa baris = terlihat penuh.
 */
class ScheduleVisibility extends Model
{
    protected $fillable = ['business_line_id', 'year', 'month', 'mode', 'date_from', 'date_to', 'updated_by'];

    protected function casts(): array
    {
        return [
            'mode' => VisibilityMode::class,
            'date_from' => DateOnly::class,
            'date_to' => DateOnly::class,
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (ScheduleVisibility $visibility) {
            $visibility->business_line_id ??= BusinessLine::defaultId();
        });
    }

    public static function forMonth(int $year, int $month, BusinessLine|int|null $line = null): self
    {
        $lineId = RequestPeriod::lineId($line);

        return static::firstWhere(['business_line_id' => $lineId, 'year' => $year, 'month' => $month])
            ?? new static(['business_line_id' => $lineId, 'year' => $year, 'month' => $month, 'mode' => VisibilityMode::Full]);
    }

    /**
     * Simpan pengaturan bulan tsb untuk satu lini.
     *
     * @param  array<string, mixed>  $values
     */
    public static function put(int $year, int $month, BusinessLine|int|null $line, array $values): self
    {
        return static::updateOrCreate(['business_line_id' => RequestPeriod::lineId($line), 'year' => $year, 'month' => $month], $values);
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
