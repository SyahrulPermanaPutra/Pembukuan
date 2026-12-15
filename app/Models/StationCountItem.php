<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Satu barang dalam hitung sisa stasiun (snapshot rumus):
 * usage = opening + received - spoiled - wasted - closing. Minus = sisa fisik lebih banyak dari perkiraan.
 */
class StationCountItem extends Model
{
    public $timestamps = false;

    protected $fillable = ['station_count_id', 'stock_item_id', 'opening', 'received', 'spoiled', 'wasted', 'closing', 'usage'];

    protected function casts(): array
    {
        return [
            'opening' => 'float',
            'received' => 'float',
            'spoiled' => 'float',
            'wasted' => 'float',
            'closing' => 'float',
            'usage' => 'float',
        ];
    }

    public function stationCount(): BelongsTo
    {
        return $this->belongsTo(StationCount::class);
    }

    public function item(): BelongsTo
    {
        return $this->belongsTo(StockItem::class, 'stock_item_id');
    }
}
