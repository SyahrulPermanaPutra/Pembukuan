<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Master barang stok (bahan baku, kemasan, dll). Saldonya per outlet ada di stock_levels.
 */
class StockItem extends Model
{
    use HasFactory;

    protected $fillable = ['name', 'unit', 'recipe_unit', 'recipe_unit_per_unit', 'category', 'default_min_quantity', 'is_active', 'sort_order'];

    protected function casts(): array
    {
        return [
            'default_min_quantity' => 'float',
            'recipe_unit_per_unit' => 'float',
            'is_active' => 'boolean',
            'sort_order' => 'integer',
        ];
    }

    protected static function booted(): void
    {
        // Setiap barang baru langsung punya baris saldo di semua outlet.
        static::created(function (StockItem $item) {
            foreach (Outlet::pluck('id') as $outletId) {
                StockLevel::firstOrCreate(
                    ['outlet_id' => $outletId, 'stock_item_id' => $item->id],
                    ['quantity' => 0, 'min_quantity' => $item->default_min_quantity],
                );
            }
        });
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }

    public function scopeOrdered(Builder $query): Builder
    {
        return $query->orderBy('sort_order')->orderBy('name');
    }

    /**
     * Satuan takaran di resep (mis. g); tanpa satuan resep = satuan stok.
     */
    public function recipeUnit(): string
    {
        return $this->recipe_unit ?: $this->unit;
    }

    public function levels(): HasMany
    {
        return $this->hasMany(StockLevel::class);
    }

    public function movements(): HasMany
    {
        return $this->hasMany(StockMovement::class);
    }
}
