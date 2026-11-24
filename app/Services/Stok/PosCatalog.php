<?php

namespace App\Services\Stok;

use App\Models\PosMenu;
use App\Models\PosModifier;
use Illuminate\Support\Facades\DB;

/**
 * Daftar menu & modifier POS untuk halaman resep, disusun dari penjualan yang sudah disinkron
 * (pos_item_sales / pos_modifier_sales). Nama mengikuti penjualan terbaru (nama di POS bisa berubah).
 * Menu yang tidak terjual lagi tetap ada (resepnya tidak hilang). Dipanggil setiap sinkron selesai.
 */
class PosCatalog
{
    /**
     * @return array{menus: int, modifiers: int} jumlah menu & modifier yang dikenal
     */
    public function refresh(): array
    {
        $menus = [];
        foreach (DB::table('pos_item_sales')->lazyById(1000, 'id') as $row) {
            $key = $row->pos_item_id.'|'.$row->pos_variant_id;
            $sold = substr((string) $row->sales_date, 0, 10);
            if (isset($menus[$key]) && $menus[$key]['last_sold_on'] > $sold) {
                continue;
            }
            $menus[$key] = [
                'pos_item_id' => $row->pos_item_id, 'pos_variant_id' => $row->pos_variant_id, 'name' => $row->item_name,
                'variant_name' => $row->variant_name, 'category_name' => $row->category_name, 'last_sold_on' => $sold,
            ];
        }

        $modifiers = [];
        foreach (DB::table('pos_modifier_sales')->lazyById(1000, 'id') as $row) {
            $sold = substr((string) $row->sales_date, 0, 10);
            if (! isset($modifiers[$row->pos_modifier_id]) || $modifiers[$row->pos_modifier_id]['sold'] <= $sold) {
                $modifiers[$row->pos_modifier_id] = ['pos_modifier_id' => $row->pos_modifier_id, 'name' => $row->modifier_name, 'sold' => $sold];
            }
        }

        foreach (array_chunk(array_values($menus), 500) as $chunk) {
            PosMenu::upsert($chunk, ['pos_item_id', 'pos_variant_id'], ['name', 'variant_name', 'category_name', 'last_sold_on']);
        }
        $modifierRows = array_map(fn (array $m) => ['pos_modifier_id' => $m['pos_modifier_id'], 'name' => $m['name']], array_values($modifiers));
        foreach (array_chunk($modifierRows, 500) as $chunk) {
            PosModifier::upsert($chunk, ['pos_modifier_id'], ['name']);
        }

        return ['menus' => PosMenu::count(), 'modifiers' => PosModifier::count()];
    }
}
