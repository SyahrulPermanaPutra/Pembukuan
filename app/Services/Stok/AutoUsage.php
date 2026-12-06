<?php

namespace App\Services\Stok;

use App\Models\Outlet;
use App\Models\StockItem;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Pemakaian harian otomatis untuk barang di config `stok.auto_usage` (Cup, Cup Teh, Yakult, Madu, Degan Ijo),
 * dihitung dari penjualan POS yang sudah disinkron (pos_item_sales): setiap porsi menu yang namanya
 * cocok dengan pola barang = 1 satuan barang itu. Menu baru di POS otomatis ikut bila namanya cocok.
 *
 * - Aktif mulai `stok.auto_usage_from`; kosong = mati (barang tetap diinput manual oleh PIC).
 * - Hanya outlet yang terhubung ke POS; outlet lain tetap input manual.
 * - Per shift saat rekap dikirim (penjualan shift POS itu, forShift + StockLedger::recordShiftAutomaticUsage),
 *   lalu sinkron malam mencatat sisanya (penjualan hari itu − yang sudah tercatat), sekali per outlet + tanggal;
 *   refund yang menyusul setelah hari itu tercatat tidak mengubahnya lagi.
 * - Hitung fisik harian (malam, dari rekap) barang otomatis: penjualan hari itu sampai saat hitung dicatat
 *   dulu (recordBeforeCount), lalu stok disetel ke fisik; sinkron malam tidak mengurangi barang itu lagi.
 */
class AutoUsage
{
    public function __construct(private StockLedger $ledger) {}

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
     * Saat hitung fisik harian: catat penjualan POS hari itu (sudah disinkron) yang belum tercatat untuk barang
     * otomatis yang dihitung, supaya selisih hitung fisik hanya berisi barang hilang/salah hitung.
     *
     * @param  list<int>  $itemIds  barang otomatis yang dihitung fisik
     */
    public function recordBeforeCount(Outlet $outlet, CarbonImmutable $date, array $itemIds): int
    {
        $quantities = array_intersect_key($this->quantities($outlet, $date, $date), array_flip($itemIds));

        return $this->ledger->recordAutomaticUsage($outlet, $date, $quantities, beforeDailyCount: true);
    }

    /**
     * Pemakaian satu outlet menurut penjualan POS pada rentang tanggal kerja (inklusif).
     *
     * @return array<int, float> stock_item_id => jumlah
     */
    public function quantities(Outlet $outlet, CarbonImmutable $from, CarbonImmutable $to): array
    {
        $sales = DB::table('pos_item_sales')->where('outlet_id', $outlet->id)
            ->whereBetween('sales_date', [$from->toDateString(), $to->toDateString()])
            ->groupBy('item_name', 'variant_name')
            ->selectRaw('item_name, variant_name, SUM(quantity) as quantity')->get();

        return $this->fromMenus($sales->mapWithKeys(fn ($sale) => [trim($sale->item_name.' '.$sale->variant_name) => (float) $sale->quantity])->all());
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
        return self::activeOn($outlet, $date) ? $this->fromMenus($menus) : [];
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
    private function fromMenus(array $menus): array
    {
        $patterns = array_change_key_case(config('stok.auto_usage'), CASE_LOWER);
        $itemIds = StockItem::all(['id', 'name'])->filter(fn (StockItem $i) => isset($patterns[mb_strtolower($i->name)]))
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

    /**
     * Catat pemakaian untuk setiap tanggal dalam rentang (mulai tanggal aktif) yang belum tercatat.
     *
     * @return int jumlah baris pemakaian yang dicatat
     */
    public function recordRange(Outlet $outlet, CarbonImmutable $from, CarbonImmutable $to): int
    {
        if (! self::enabled() || $outlet->pos_outlet_id === null) {
            return 0;
        }

        $rows = 0;
        for ($date = $from->max(CarbonImmutable::parse(config('stok.auto_usage_from'))); $date->lte($to); $date = $date->addDay()) {
            $rows += $this->ledger->recordAutomaticUsage($outlet, $date, $this->quantities($outlet, $date, $date));
        }

        return $rows;
    }
}
