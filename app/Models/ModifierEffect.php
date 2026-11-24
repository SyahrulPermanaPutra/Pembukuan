<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Efek modifier ke satu bahan, per porsi: takaran resep × multiplier + extra_quantity (satuan resep).
 * Contoh: Tanpa Gula = Gula ×0; Sedikit Gula = Gula ×0,5; Kantong Plastik = Kresek ×1 +1.
 */
class ModifierEffect extends Model
{
    public $timestamps = false;

    protected $fillable = ['pos_modifier_id', 'stock_item_id', 'multiplier', 'extra_quantity'];

    protected function casts(): array
    {
        return ['multiplier' => 'float', 'extra_quantity' => 'float'];
    }

    public function modifier(): BelongsTo
    {
        return $this->belongsTo(PosModifier::class, 'pos_modifier_id');
    }

    public function stockItem(): BelongsTo
    {
        return $this->belongsTo(StockItem::class);
    }
}
