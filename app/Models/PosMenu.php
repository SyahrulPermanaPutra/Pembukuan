<?php

namespace App\Models;

use App\Casts\DateOnly;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Menu (item + varian) di POS XenPOS. Diisi otomatis dari penjualan oleh PosCatalog; admin hanya mengisi resepnya.
 */
class PosMenu extends Model
{
    protected $fillable = ['pos_item_id', 'pos_variant_id', 'name', 'variant_name', 'category_name', 'last_sold_on'];

    protected function casts(): array
    {
        return ['last_sold_on' => DateOnly::class];
    }

    public function recipeLines(): HasMany
    {
        return $this->hasMany(RecipeLine::class);
    }

    public function fullName(): string
    {
        return $this->variant_name ? "{$this->name} – {$this->variant_name}" : $this->name;
    }
}
