<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Urutan tampil barang stok lini Degan: Degan & Degan Ijo paling atas, lalu sesuai lembar stok fisik outlet
 * (Sirup Mangga ... Jeruk Nipis). Barang lain (mis. Cup Teh) dipindah ke bawah dengan urutan relatif tetap.
 */
return new class extends Migration
{
    private const ORDER = [
        'Degan', 'Degan Ijo', 'Sirup Mangga', 'Sirup Markisa', 'Sirup Melon', 'Sirup Leci', 'Sirup Lemon', 'Sirup Strawberry',
        'Madu', 'SKM/SUSU', 'Gula', 'Sedotan', 'Plastik 1/2 Kg', 'Plastik 1 Kg', 'Kresek Oz', 'Kresek Kecil',
        'Kresek Besar', 'Karet', 'Sealer Lid', 'Thermal', 'Cup', 'Sunlight', 'Super Pell', 'Yakult', 'Jeruk Nipis',
    ];

    public function up(): void
    {
        $line = DB::table('business_lines')->where('code', 'degan')->value('id');
        if (! $line) {
            return;
        }

        $items = DB::table('stock_items')->where('business_line_id', $line);
        $items->clone()->whereNotIn('name', self::ORDER)->update(['sort_order' => DB::raw('sort_order + 100')]);
        foreach (self::ORDER as $position => $name) {
            $items->clone()->where('name', $name)->update(['sort_order' => $position + 1]);
        }
    }

    public function down(): void
    {
        // Urutan lama tidak disimpan; tidak dikembalikan.
    }
};
