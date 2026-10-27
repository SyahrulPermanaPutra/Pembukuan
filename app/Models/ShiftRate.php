<?php

namespace App\Models;

use App\Casts\DateOnly;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Collection;

/**
 * Upah per shift yang berlaku mulai tanggal tertentu. Shift dibayar dengan tarif
 * terbaru yang effective_from-nya ≤ tanggal kerja; sebelum tarif pertama dipakai config payroll.
 */
class ShiftRate extends Model
{
    protected $fillable = ['amount', 'effective_from', 'created_by'];

    protected function casts(): array
    {
        return [
            'amount' => 'integer',
            'effective_from' => DateOnly::class,
        ];
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /**
     * @return Collection<int, self> terurut dari yang terbaru
     */
    public static function timeline(): Collection
    {
        return static::query()->orderByDesc('effective_from')->get();
    }

    /**
     * @param  Collection<int, self>|null  $timeline  hasil timeline() agar tidak query berulang
     */
    public static function amountOn(CarbonInterface|string $date, ?Collection $timeline = null): int
    {
        $day = is_string($date) ? $date : $date->toDateString();
        $rate = ($timeline ?? static::timeline())->first(fn (self $r) => $r->effective_from->toDateString() <= $day);

        return $rate?->amount ?? (int) config('payroll.default_shift_rate');
    }
}
