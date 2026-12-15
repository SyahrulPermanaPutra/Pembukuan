<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Satu barang dalam permintaan stasiun: jumlah diminta karyawan vs diberikan gudang (null = belum diserahkan).
 */
class StockRequestItem extends Model
{
    public $timestamps = false;

    protected $fillable = ['stock_request_id', 'stock_item_id', 'quantity_requested', 'quantity_given'];

    protected function casts(): array
    {
        return [
            'quantity_requested' => 'float',
            'quantity_given' => 'float',
        ];
    }

    public function request(): BelongsTo
    {
        return $this->belongsTo(StockRequest::class, 'stock_request_id');
    }

    public function item(): BelongsTo
    {
        return $this->belongsTo(StockItem::class, 'stock_item_id');
    }
}
