<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Satu barang dalam stok opname: stok sistem vs fisik, dan pemakaian tercatat sejak opname sebelumnya.
 */
class StockCountItem extends Model
{
    public $timestamps = false;

    protected $fillable = ['stock_count_id', 'stock_item_id', 'usage_quantity', 'system_quantity', 'physical_quantity', 'difference'];

    protected function casts(): array
    {
        return [
            'usage_quantity' => 'float',
            'system_quantity' => 'float',
            'physical_quantity' => 'float',
            'difference' => 'float',
        ];
    }

    public function stockCount(): BelongsTo
    {
        return $this->belongsTo(StockCount::class);
    }

    public function item(): BelongsTo
    {
        return $this->belongsTo(StockItem::class, 'stock_item_id');
    }
}
