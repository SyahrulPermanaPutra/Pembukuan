<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Saldo stok satu barang di satu outlet, plus batas minimum untuk peringatan.
 */
class StockLevel extends Model
{
    protected $fillable = ['outlet_id', 'stock_item_id', 'quantity', 'min_quantity'];

    protected function casts(): array
    {
        return [
            'quantity' => 'float',
            'min_quantity' => 'float',
        ];
    }

    public function outlet(): BelongsTo
    {
        return $this->belongsTo(Outlet::class);
    }

    public function item(): BelongsTo
    {
        return $this->belongsTo(StockItem::class, 'stock_item_id');
    }

    /**
     * Stok di bawah atau sama dengan batas minimum (hanya bila minimum diisi).
     */
    public function scopeLow(Builder $query): Builder
    {
        return $query->where('min_quantity', '>', 0)->whereColumn('quantity', '<=', 'min_quantity');
    }

    public function isLow(): bool
    {
        return $this->min_quantity > 0 && $this->quantity <= $this->min_quantity;
    }
}
