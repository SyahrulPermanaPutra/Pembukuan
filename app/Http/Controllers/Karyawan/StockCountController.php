<?php

namespace App\Http\Controllers\Karyawan;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Karyawan\Concerns\SelectsStockOutlet;
use App\Http\Requests\Karyawan\StoreStockCountRequest;
use App\Models\Outlet;
use App\Models\StockCount;
use App\Models\StockItem;
use App\Services\Stok\CountSchedule;
use App\Services\Stok\StockLedger;
use App\Support\IndonesianCalendar;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Stok opname mingguan: karyawan menghitung fisik semua barang (kecuali degan, dihitung di form rekap); selisih dengan catatan terlihat langsung.
 */
class StockCountController extends Controller
{
    use SelectsStockOutlet;

    public function create(Request $request, CountSchedule $schedule): View
    {
        $outlet = $this->stockOutlet($request);

        return view('karyawan.stock.count', [
            'outlet' => $outlet,
            'items' => StockItem::active()->weeklyCounted()->forLine($outlet)->with('category')->ordered()->get(),
            'dailyCounted' => StockItem::active()->forLine($outlet)->where('daily_count', true)->ordered()->pluck('name'),
            'isCountDay' => $schedule->isOpen($outlet),
            'isCatchUp' => $schedule->isCatchUp(),
            'lastCountDay' => $schedule->lastCountDay(),
            'countDayName' => IndonesianCalendar::dayName((int) config('stok.count_weekday')),
            'todayCount' => StockCount::with('items.item')->where('outlet_id', $outlet->id)
                ->where('count_date', today()->toDateString())->first(),
        ]);
    }

    public function store(StoreStockCountRequest $request, StockLedger $ledger): RedirectResponse
    {
        $outlet = Outlet::findOrFail($request->integer('outlet_id'));
        $ledger->submitCount($outlet, today(), $request->validated('items'), $request->user('employee'), $request->validated('note'));

        return redirect()->route('karyawan.stock.count', ['outlet' => $outlet->id])
            ->with('status', 'Stok opname tersimpan. Stok outlet sekarang mengikuti hasil hitung fisik.');
    }
}
