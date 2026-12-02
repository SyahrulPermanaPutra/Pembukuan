<?php

namespace App\Services\Stok;

use App\Enums\StockMovementType;
use App\Models\Outlet;
use App\Models\StockItem;
use App\Models\StockLevel;
use App\Models\StockMovement;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Rekomendasi belanja Senin per outlet: kebutuhan 1 minggu (Senin–Minggu) semua barang aktif.
 *
 *   perlu dibeli = prediksi pemakaian seminggu + stok minimum − stok tercatat sekarang (minus dianggap 0),
 *   dibulatkan ke atas; tidak pernah negatif.
 *
 * Prediksi = rata-rata pemakaian per minggu dalam 4 minggu terakhir (sampai kemarin) × faktor musim.
 * - Barang otomatis (config stok.auto_usage) di outlet yang terhubung POS: dari penjualan POS.
 * - Barang lain / outlet tanpa POS: dari pemakaian yang dicatat PIC.
 * - Faktor musim = total porsi POS minggu yang sama tahun lalu ÷ rata-rata mingguan 4 minggu
 *   sebelumnya (tahun lalu), dibatasi 0,5–2. Tanpa data setahun lalu yang lengkap = 1.
 * Stok tercatat sudah disetel ke hitung fisik saat opname Jumat (+ pemakaian sesudahnya), jadi dibuka Senin ≈ sisa fisik.
 */
class ShoppingList
{
    public const BASE_WEEKS = 4;

    private const FACTOR_MIN = 0.5;

    private const FACTOR_MAX = 2.0;

    public function __construct(private AutoUsage $autoUsage) {}

    /**
     * Senin minggu belanja: hari ini bila Senin, selain itu Senin berikutnya.
     */
    public static function weekStart(CarbonImmutable $today): CarbonImmutable
    {
        return $today->isMonday() ? $today : $today->next(CarbonImmutable::MONDAY);
    }

    /**
     * @return array{week_start: CarbonImmutable, week_end: CarbonImmutable, base_from: CarbonImmutable, base_to: CarbonImmutable,
     *     factor: float, factor_known: bool,
     *     rows: list<array{item: StockItem, stock: float, forecast: float, minimum: float, need: int, from_pos: bool}>}
     */
    public function forOutlet(Outlet $outlet, ?CarbonImmutable $today = null): array
    {
        $today ??= CarbonImmutable::today();
        $weekStart = self::weekStart($today);
        $baseTo = $today->subDay();
        $baseFrom = $baseTo->subDays(7 * self::BASE_WEEKS - 1);
        [$factor, $factorKnown] = $this->seasonalFactor($outlet, $weekStart, $baseFrom, $baseTo);

        $posItemIds = [];
        $posUsage = [];
        if ($outlet->pos_outlet_id !== null) {
            $posItemIds = StockItem::whereIn('name', array_keys(config('stok.auto_usage')))->pluck('id')->all();
            $posUsage = $this->autoUsage->quantities($outlet, $baseFrom, $baseTo);
        }
        $manualUsage = StockMovement::query()
            ->where('outlet_id', $outlet->id)->where('type', StockMovementType::Usage)->where('is_automatic', false)
            ->whereBetween('movement_date', [$baseFrom->toDateString(), $baseTo->toDateString()])
            ->groupBy('stock_item_id')->selectRaw('stock_item_id, -SUM(quantity) as used')
            ->pluck('used', 'stock_item_id');
        $levels = StockLevel::where('outlet_id', $outlet->id)->get()->keyBy('stock_item_id');

        $rows = StockItem::active()->ordered()->get()->map(function (StockItem $item) use ($posItemIds, $posUsage, $manualUsage, $levels, $factor) {
            $fromPos = in_array($item->id, $posItemIds, true);
            $used = (float) ($fromPos ? ($posUsage[$item->id] ?? 0) : ($manualUsage[$item->id] ?? 0));
            $forecast = round($used / self::BASE_WEEKS * $factor, 2);
            $level = $levels->get($item->id);
            $stock = (float) ($level?->quantity ?? 0);
            $minimum = (float) ($level?->min_quantity ?? $item->default_min_quantity);

            return [
                'item' => $item, 'stock' => $stock, 'forecast' => $forecast, 'minimum' => $minimum,
                'need' => (int) max(0, ceil(round($forecast + $minimum - max(0, $stock), 2))), 'from_pos' => $fromPos,
            ];
        })->values()->all();

        return [
            'week_start' => $weekStart, 'week_end' => $weekStart->addDays(6), 'base_from' => $baseFrom, 'base_to' => $baseTo,
            'factor' => $factor, 'factor_known' => $factorKnown, 'rows' => $rows,
        ];
    }

    /**
     * @return array{0: float, 1: bool} faktor, dan apakah dihitung dari data (false = 1 karena data kurang)
     */
    private function seasonalFactor(Outlet $outlet, CarbonImmutable $weekStart, CarbonImmutable $baseFrom, CarbonImmutable $baseTo): array
    {
        if ($outlet->pos_outlet_id === null) {
            return [1.0, false];
        }

        // 364 hari = 52 minggu, supaya harinya sama (Senin tetap Senin).
        $lastYearBaseFrom = $baseFrom->subDays(364);
        $firstSale = DB::table('pos_item_sales')->where('outlet_id', $outlet->id)->min('sales_date');
        if ($firstSale === null || substr((string) $firstSale, 0, 10) > $lastYearBaseFrom->toDateString()) {
            return [1.0, false];
        }

        $total = fn (CarbonImmutable $from, CarbonImmutable $to) => (float) DB::table('pos_item_sales')->where('outlet_id', $outlet->id)
            ->whereBetween('sales_date', [$from->toDateString(), $to->toDateString()])->sum('quantity');
        $lastYearWeek = $total($weekStart->subDays(364), $weekStart->subDays(364 - 6));
        $lastYearBaseWeekly = $total($lastYearBaseFrom, $baseTo->subDays(364)) / self::BASE_WEEKS;
        if ($lastYearWeek <= 0 || $lastYearBaseWeekly <= 0) {
            return [1.0, false];
        }

        return [round(min(self::FACTOR_MAX, max(self::FACTOR_MIN, $lastYearWeek / $lastYearBaseWeekly)), 2), true];
    }
}
