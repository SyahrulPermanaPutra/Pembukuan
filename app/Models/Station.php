<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Stasiun kerja di satu lini bisnis (mis. Bar, CS & Server, Kitchen). Karyawan masuk satu stasiun
 * dan hanya dijadwalkan di slot stasiunnya.
 */
class Station extends Model
{
    protected $fillable = ['business_line_id', 'name', 'sort_order'];

    protected function casts(): array
    {
        return ['sort_order' => 'integer'];
    }

    public function businessLine(): BelongsTo
    {
        return $this->belongsTo(BusinessLine::class);
    }

    public function employees(): HasMany
    {
        return $this->hasMany(Employee::class);
    }

    /**
     * Barang yang boleh diminta stasiun ini ke gudang (diatur di form Barang).
     */
    public function stockItems(): BelongsToMany
    {
        return $this->belongsToMany(StockItem::class, 'station_stock_item');
    }
}
