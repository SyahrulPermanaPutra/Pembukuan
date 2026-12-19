<?php

namespace Database\Seeders;

use App\Models\BusinessLine;
use App\Models\StockCategory;
use App\Models\StockItem;
use Illuminate\Database\Seeder;

/**
 * Master barang stok awal lini Degan beserta stok minimum per outlet. Barang yang sudah ada (berdasarkan nama)
 * tidak disentuh, jadi aman dijalankan ulang tiap deploy; ubah satuan/minimum lewat panel admin.
 * Saldo awal tetap 0 — isi lewat Stok Opname. Baris saldo per outlet dibuat otomatis oleh StockItem.
 */
class StockItemSeeder extends Seeder
{
    /**
     * @var list<array{0: string, 1: string, 2: string, 3: int}> [nama, satuan, kategori, stok minimum]
     */
    private const ITEMS = [
        ['Degan', 'butir', 'Bahan baku', 0],
        ['Sirup Mangga', 'botol', 'Bahan baku', 2],
        ['Sirup Markisa', 'botol', 'Bahan baku', 2],
        ['Sirup Melon', 'botol', 'Bahan baku', 2],
        ['Sirup Leci', 'botol', 'Bahan baku', 2],
        ['Sirup Lemon', 'botol', 'Bahan baku', 2],
        ['Sirup Strawberry', 'botol', 'Bahan baku', 2],
        ['Madu', 'sachet', 'Bahan baku', 30],
        ['SKM/SUSU', 'kaleng', 'Bahan baku', 15],
        ['Gula', 'kg', 'Bahan baku', 40],
        ['Sedotan', 'pack', 'Kemasan', 20],
        ['Plastik 1/2 Kg', 'pack', 'Kemasan', 20],
        ['Plastik 1 Kg', 'pack', 'Kemasan', 20],
        ['Kresek Oz', 'pack', 'Kemasan', 20],
        ['Kresek Kecil', 'pack', 'Kemasan', 20],
        ['Kresek Besar', 'pack', 'Kemasan', 20],
        ['Karet', 'pack', 'Kemasan', 1],
        ['Sealer Lid', 'roll', 'Kemasan', 2],
        ['Thermal', 'roll', 'Kemasan', 20],
        ['Cup', 'pcs', 'Kemasan', 500],
        ['Sunlight', 'botol', 'Kebersihan', 0],
        ['Super Pell', 'botol', 'Kebersihan', 0],
        ['Yakult', 'botol', 'Bahan baku', 20],
        ['Jeruk Nipis', 'kg', 'Bahan baku', 0],
        ['Cup Teh', 'pcs', 'Kemasan', 200],
    ];

    public function run(): void
    {
        $created = 0;
        $line = BusinessLine::defaultId();
        foreach (self::ITEMS as $order => [$name, $unit, $category, $minimum]) {
            $item = StockItem::firstOrCreate(['business_line_id' => $line, 'name' => $name], fn () => [
                'unit' => $unit,
                'stock_category_id' => StockCategory::idFor($line, $category),
                'default_min_quantity' => $minimum,
                'is_active' => true,
                'can_waste' => in_array($name, ['Degan', 'Gula', 'Cup', 'Cup Teh'], true),
                'recap_usage_required' => in_array($name, ['Degan', 'Gula'], true),
                'sort_order' => $order,
            ]);
            $created += (int) $item->wasRecentlyCreated;
        }

        $this->command?->info("Barang stok: {$created} baru, ".(count(self::ITEMS) - $created).' sudah ada (tidak diubah).');
    }
}
