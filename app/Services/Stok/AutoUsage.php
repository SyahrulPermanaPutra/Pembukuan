<?php

namespace App\Services\Stok;

use App\Models\Outlet;
use App\Models\StockItem;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Pemakaian harian otomatis untuk barang di config `stok.auto_usage` (Cup, Cup Teh, Yakult, Madu),
 * dihitung dari penjualan POS yang sudah disinkron (pos_item_sales): setiap porsi menu yang namanya
 * cocok dengan pola barang = 1 satuan barang itu. Menu baru di POS otomatis ikut bila namanya cocok.
 *
 * - Aktif mulai `stok.auto_usage_from`; kosong = mati (barang tetap diinput manual oleh PIC).
 * - Dicatat sekali per outlet + tanggal (lihat StockLedger::recordAutomaticUsage); refund yang
 *   menyusul setelah hari itu tercatat tidak mengubahnya lagi.
 */
class AutoUsage
{
    public function __construct(private StockLedger $ledger) {}

    public static function enabled(): bool
    {
        return filled(config('stok.auto_usage_from'));
    }

    /**
     * Barang ini dicatat otomatis (jadi tidak diinput PIC)?
     */
    public static function covers(StockItem $item): bool
    {
        return self::enabled() && array_key_exists($item->name, config('stok.auto_usage'));
    }

    /**
     * Pemakaian satu outlet pada satu tanggal kerja.
     *
     * @return array<int, float> stock_item_id => jumlah
     */
    public function quantities(Outlet $outlet, CarbonImmutable $date): array
    {
        $patterns = config('stok.auto_usage');
        $itemIds = StockItem::whereIn('name', array_keys($patterns))->pluck('id', 'name');

        $totals = [];
        $sales = DB::table('pos_item_sales')->where('outlet_id', $outlet->id)->where('sales_date', $date->toDateString())->get();
        foreach ($sales as $sale) {
            $menu = trim($sale->item_name.' '.$sale->variant_name);
            foreach ($patterns as $itemName => $pattern) {
                if (isset($itemIds[$itemName]) && preg_match($pattern, $menu)) {
                    $totals[$itemIds[$itemName]] = ($totals[$itemIds[$itemName]] ?? 0) + (float) $sale->quantity;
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
        if (! self::enabled()) {
            return 0;
        }

        $rows = 0;
        for ($date = $from->max(CarbonImmutable::parse(config('stok.auto_usage_from'))); $date->lte($to); $date = $date->addDay()) {
            $rows += $this->ledger->recordAutomaticUsage($outlet, $date, $this->quantities($outlet, $date));
        }

        return $rows;
    }
}
