<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Collection;

/**
 * Kategori barang stok per lini bisnis (menu Kategori Barang). Urutan kategori = urutan kelompok di form
 * barang masuk & opname (sebaiknya sama dengan susunan rak/gudang). Barang tanpa kategori masuk "Lainnya".
 */
class StockCategory extends Model
{
    public const UNCATEGORIZED = 'Lainnya';

    protected $fillable = ['business_line_id', 'name', 'sort_order'];

    protected function casts(): array
    {
        return ['business_line_id' => 'integer', 'sort_order' => 'integer'];
    }

    public function scopeOrdered(Builder $query): Builder
    {
        return $query->orderBy('sort_order')->orderBy('name');
    }

    public function items(): HasMany
    {
        return $this->hasMany(StockItem::class);
    }

    /**
     * Id kategori bernama $name di lini itu; dibuat (di urutan terakhir) bila belum ada. Untuk seeder.
     */
    public static function idFor(int $lineId, string $name): int
    {
        return static::firstOrCreate(['business_line_id' => $lineId, 'name' => $name],
            ['sort_order' => (int) static::where('business_line_id', $lineId)->max('sort_order') + 1])->id;
    }

    /**
     * Kelompokkan barang per kategori: urutan kategori lalu urutan barang; tanpa kategori di akhir ("Lainnya").
     * Barang perlu relasi `category` (eager load).
     *
     * @template T
     *
     * @param  Collection<int, T>  $rows  barang, atau baris berisi barang
     * @param  (callable(T): StockItem)|null  $item  ambil barang dari baris
     * @return Collection<string, Collection<int, T>>
     */
    public static function group(Collection $rows, ?callable $item = null): Collection
    {
        $item ??= fn ($row) => $row;

        return $rows
            ->sortBy(fn ($row) => [$item($row)->category?->sort_order ?? PHP_INT_MAX, $item($row)->category?->name ?? '', $item($row)->sort_order, $item($row)->name])
            ->groupBy(fn ($row) => $item($row)->category?->name ?? self::UNCATEGORIZED);
    }
}
