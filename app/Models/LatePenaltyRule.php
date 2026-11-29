<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * Tingkat potongan telat: tiap absen masuk yang telat >= `min_minutes` dipotong `amount`,
 * atau `amount` × menit telat bila `per_minute` (mis. telat 16 menit × Rp1.000 = Rp16.000).
 * Per absen masuk dipakai SATU tingkat tertinggi yang tercapai (tidak dijumlah).
 */
class LatePenaltyRule extends Model
{
    protected $fillable = ['min_minutes', 'amount', 'per_minute', 'is_active'];

    protected function casts(): array
    {
        return [
            'min_minutes' => 'integer',
            'amount' => 'integer',
            'per_minute' => 'boolean',
            'is_active' => 'boolean',
        ];
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }

    public function penaltyFor(int $lateMinutes): int
    {
        return $this->per_minute ? $this->amount * $lateMinutes : $this->amount;
    }
}
