<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Modifier di POS (mis. "Tanpa Gula"). Diisi otomatis dari penjualan oleh PosCatalog; admin mengatur efeknya ke resep.
 */
class PosModifier extends Model
{
    protected $fillable = ['pos_modifier_id', 'name'];

    public function effects(): HasMany
    {
        return $this->hasMany(ModifierEffect::class);
    }
}
