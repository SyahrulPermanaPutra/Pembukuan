<?php

namespace App\Services\Stok;

use App\Models\Outlet;
use App\Models\StockItem;
use Carbon\CarbonImmutable;

/**
 * Pemakaian otomatis untuk barang di config `stok.auto_usage` (Cup, Cup Teh, Yakult, Madu, Degan Ijo),
 * dihitung dari penjualan shift POS saat rekap shift dikirim: setiap porsi menu yang namanya cocok dengan
 * pola barang = 1 satuan barang itu. Menu baru di POS otomatis ikut bila namanya cocok.
 *
 * - Aktif mulai `stok.auto_usage_from`; kosong = mati (barang tetap diinput manual).
 * - Hanya outlet yang terhubung ke POS; outlet lain tetap input manual.
 * - Hanya per shift (forShift + StockLedger::recordShiftAutomaticUsage), tanpa sinkron malam: POS gagal saat
 *   rekap = pemakaian shift itu tidak tercatat (peringatan rekap), selisihnya muncul di opname / hitung fisik.
 */
class AutoUsage
{
    public static function enabled(): bool
    {
        return filled(config('stok.auto_usage_from'));
    }

    /**
     * Barang ini dicatat otomatis di outlet ini (jadi tidak diinput PIC)?
     */
    public static function covers(StockItem $item, Outlet $outlet): bool
    {
        return self::enabled() && $outlet->pos_outlet_id !== null
            && in_array(mb_strtolower($item->name), array_map('mb_strtolower', array_keys(config('stok.auto_usage'))), true);
    }

    /**
     * Pemakaian satu shift dari porsi terjual per menu (PosSales::forShift()['items']).
     * Kosong bila fitur mati, outlet tanpa POS, atau tanggal sebelum tanggal aktif.
     *
     * @param  array<string, float>  $menus  "item varian" => porsi
     * @return array<int, float> stock_item_id => jumlah
     */
    public function forShift(Outlet $outlet, CarbonImmutable $date, array $menus): array
    {
        return self::activeOn($outlet, $date) ? $this->fromMenus($outlet, $menus) : [];
    }

    /**
     * Pemakaian otomatis berlaku di outlet ini pada tanggal ini?
     */
    public static function activeOn(Outlet $outlet, CarbonImmutable $date): bool
    {
        return self::enabled() && $outlet->pos_outlet_id !== null && $date->gte(CarbonImmutable::parse(config('stok.auto_usage_from')));
    }

    /**
     * @param  array<string, float>  $menus  "item varian" => porsi
     * @return array<int, float> stock_item_id => jumlah
     */
    private function fromMenus(Outlet $outlet, array $menus): array
    {
        $patterns = array_change_key_case(config('stok.auto_usage'), CASE_LOWER);
        $itemIds = StockItem::forLine($outlet)->get(['id', 'name'])->filter(fn (StockItem $i) => isset($patterns[mb_strtolower($i->name)]))
            ->mapWithKeys(fn (StockItem $i) => [mb_strtolower($i->name) => $i->id]);

        $totals = [];
        foreach ($menus as $menu => $quantity) {
            foreach ($patterns as $itemName => $pattern) {
                if (isset($itemIds[$itemName]) && preg_match($pattern, (string) $menu)) {
                    $totals[$itemIds[$itemName]] = ($totals[$itemIds[$itemName]] ?? 0) + (float) $quantity;
                }
            }
        }

        return $totals;
    }
}
