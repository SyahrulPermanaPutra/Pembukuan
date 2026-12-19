<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Master barang stok (bahan baku, kemasan, dll), milik satu lini bisnis: semua outlet lini itu memakai
 * daftar barang yang sama. Saldonya per outlet ada di stock_levels.
 * daily_count = boleh dihitung fisik tiap hari dari form rekap (degan putihan & ijo); tidak ikut opname mingguan.
 * can_waste = punya kolom Minus (rusak/susut) di form rekap.
 * recap_usage_required = Terpakai wajib diisi di setiap rekap (mis. Degan Utuh), kecuali barang otomatis POS.
 */
class StockItem extends Model
{
    use HasFactory;

    protected $fillable = ['business_line_id', 'name', 'unit', 'stock_category_id', 'default_min_quantity', 'is_active', 'daily_count', 'can_waste', 'recap_usage_required', 'sort_order'];

    protected function casts(): array
    {
        return [
            'business_line_id' => 'integer',
            'stock_category_id' => 'integer',
            'default_min_quantity' => 'float',
            'is_active' => 'boolean',
            'daily_count' => 'boolean',
            'can_waste' => 'boolean',
            'recap_usage_required' => 'boolean',
            'sort_order' => 'integer',
        ];
    }

    protected static function booted(): void
    {
        // Barang tanpa lini bisnis = lini bawaan (Degan).
        static::creating(function (StockItem $item) {
            $item->business_line_id ??= BusinessLine::defaultId();
        });

        // Setiap barang baru langsung punya baris saldo di semua outlet lininya.
        static::created(function (StockItem $item) {
            foreach (Outlet::forLine($item->business_line_id)->pluck('id') as $outletId) {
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
     * Barang yang dihitung di opname mingguan: barang hitung fisik harian (degan) tidak ikut,
     * karena stok fisiknya sudah disetel lewat form rekap pada hari yang tidak tentu.
     */
    public function scopeWeeklyCounted(Builder $query): Builder
    {
        return $query->where('daily_count', false);
    }

    /**
     * Barang lini bisnis ini (atau lini outlet ini).
     */
    public function scopeForLine(Builder $query, BusinessLine|Outlet|int $line): Builder
    {
        return $query->where('business_line_id', match (true) {
            $line instanceof BusinessLine => $line->id,
            $line instanceof Outlet => $line->business_line_id,
            default => $line,
        });
    }

    /**
     * Belum pernah tercatat di buku stok, transfer, opname, atau edit PIC: boleh dihapus (mis. salah tambah).
     * Yang sudah punya riwayat cukup dinonaktifkan agar catatan lama tetap utuh.
     */
    public function isUnused(): bool
    {
        return ! $this->movements()->exists()
            && ! StockEdit::where('stock_item_id', $this->id)->exists()
            && ! StockTransferItem::where('stock_item_id', $this->id)->exists()
            && ! StockCountItem::where('stock_item_id', $this->id)->exists()
            && ! StockRequestItem::where('stock_item_id', $this->id)->exists()
            && ! StockLoss::where('stock_item_id', $this->id)->exists()
            && ! StationCountItem::where('stock_item_id', $this->id)->exists();
    }

    public function businessLine(): BelongsTo
    {
        return $this->belongsTo(BusinessLine::class);
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(StockCategory::class, 'stock_category_id');
    }

    /**
     * Stasiun yang boleh meminta barang ini ke gudang (lini berstasiun); satu barang bisa untuk beberapa stasiun.
     */
    public function stations(): BelongsToMany
    {
        return $this->belongsToMany(Station::class, 'station_stock_item');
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
