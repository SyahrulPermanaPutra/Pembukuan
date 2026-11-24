<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Satu bahan dalam resep menu: takaran per porsi, dalam satuan resep barang (lihat StockItem::recipeUnit).
 */
class RecipeLine extends Model
{
    public $timestamps = false;

    protected $fillable = ['pos_menu_id', 'stock_item_id', 'quantity'];

    protected function casts(): array
    {
        return ['quantity' => 'float'];
    }

    public function menu(): BelongsTo
    {
        return $this->belongsTo(PosMenu::class, 'pos_menu_id');
    }

    public function stockItem(): BelongsTo
    {
        return $this->belongsTo(StockItem::class);
    }
}
