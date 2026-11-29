<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * Tingkat potongan telat: tiap absen masuk yang telat >= `min_minutes` dipotong `amount`.
 * Per absen masuk dipakai SATU tingkat tertinggi yang tercapai (tidak dijumlah).
 */
class LatePenaltyRule extends Model
{
    protected $fillable = ['min_minutes', 'amount', 'is_active'];

    protected function casts(): array
    {
        return [
            'min_minutes' => 'integer',
            'amount' => 'integer',
            'is_active' => 'boolean',
        ];
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }
}
