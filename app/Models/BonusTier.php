<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Tingkat bonus omset per shift: tiap petugas shift mendapat `amount` bila total transaksi
 * shift >= `min_sales` (dan selisih rekap tidak minus). Tier outlet mengalahkan tier umum.
 */
class BonusTier extends Model
{
    use HasFactory;

    protected $fillable = ['outlet_id', 'min_sales', 'amount', 'is_active'];

    protected function casts(): array
    {
        return [
            'min_sales' => 'integer',
            'amount' => 'integer',
            'is_active' => 'boolean',
        ];
    }

    public function outlet(): BelongsTo
    {
        return $this->belongsTo(Outlet::class);
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }
}
