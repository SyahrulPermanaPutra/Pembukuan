<?php

namespace App\Http\Controllers\Karyawan;

use App\Http\Controllers\Controller;
use App\Http\Requests\Karyawan\StoreRecapRequest;
use App\Models\BookkeepingEntry;
use App\Models\BookkeepingEntryEmployee;
use App\Models\Outlet;
use App\Models\StockItem;
use App\Models\StockLevel;
use App\Services\Kasir\PosSales;
use App\Services\Kasir\RecapShiftResolver;
use App\Services\Kasir\RecapSubmission;
use App\Services\Stok\AutoUsage;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\View\View;

/**
 * Rekap pembukuan per shift dari HP karyawan.
 * Outlet default = outlet jadwal hari ini; shift & tanggal kerja ditentukan server.
 * Total transaksi & online food ditampilkan dari POS (bila outlet terhubung) dan diambil ulang saat dikirim.
 * Form juga berisi pemakaian stok shift (semua petugas) dan hitung fisik harian degan (opsional).
 * Karyawan hanya melihat rekap yang ia ikuti, tanpa bisa mengubahnya.
 */
class RecapController extends Controller
{
    public function create(Request $request, RecapShiftResolver $resolver, RecapSubmission $recaps, PosSales $posSales): View
    {
        $employee = $request->user('employee');
        $outlets = Outlet::active()->ordered()->get(['id', 'name', 'code', 'latitude', 'longitude', 'pos_outlet_id']);
        $outletId = (int) old('outlet_id', $request->integer('outlet') ?: $employee->currentOutletId());
        $outlet = $outlets->firstWhere('id', $outletId) ?? $outlets->first();
        abort_if($outlet === null, 404);

        $statuses = $resolver->shiftStatuses($outlet);
        $open = $resolver->openShifts($outlet);
        $selectedKey = old('shift_key', $request->query('shift'));
        $selected = collect($open)->first(fn (array $o) => $o['shift']->id.'|'.$o['date'] === $selectedKey) ?? ($open[0] ?? null);
        $scheduled = $selected ? $recaps->scheduledFor($selected['shift']->id, $selected['date']) : collect();

        return view('karyawan.recap', [
            'employee' => $employee,
            'outlet' => $outlet,
            'outlets' => $outlets,
            'statuses' => $statuses,
            'selected' => $selected,
            'scheduled' => $scheduled,
            // array = total dari POS, string = alasan gagal, null = outlet tidak terhubung POS.
            'pos' => $selected && PosSales::isEnabledFor($outlet) ? $posSales->preview($outlet, $selected['shift'], $selected['date']) : null,
            'coworkers' => $scheduled->reject(fn ($e) => $e->id === $employee->id)->values(),
            'receiptFields' => BookkeepingEntry::RECEIPT_FIELDS,
            // Barang pemakaian otomatis (dari POS) tetap tampil, tetapi tidak diinput.
            // physical = kolom Fisik info saja (Cup, Cup Teh), tidak mengubah stok.
            'usageItems' => $selected ? $stock = $this->stockRows($outlet)->map(fn (array $row) => $row + [
                'auto' => AutoUsage::covers($row['item'], $outlet),
                'physical' => in_array($row['item']->name, config('stok.recap_physical_info'), true),
            ]) : collect(),
            'dailyCountItems' => $selected ? $stock->filter(fn (array $row) => $row['item']->daily_count)->values() : collect(),
        ]);
    }

    /**
     * Riwayat shift yang tercatat atas nama karyawan (dasar gaji), terbaru dulu.
     */
    public function history(Request $request): View
    {
        return view('karyawan.recap-history', [
            'rows' => BookkeepingEntryEmployee::query()->with(['entry.outlet:id,name', 'entry.outletShift:id,label', 'entry.submitter:id,code'])
                ->where('employee_id', $request->user('employee')->id)->latest('work_date')->latest('id')->simplePaginate(20),
        ]);
    }

    public function store(StoreRecapRequest $request, RecapSubmission $recaps): RedirectResponse
    {
        [$outletShiftId, $date] = $request->shiftKey();
        $outlet = Outlet::findOrFail($request->integer('outlet_id'));

        $entry = $recaps->submit(
            $request->user('employee'),
            $outlet,
            $outletShiftId,
            $date,
            $request->amounts(),
            $request->validated('staff') ?? [],
            $request->ip(),
            $request->location(),
            $request->usage(),
            $request->dailyCount(),
            $request->physicalInfo(),
        );

        return redirect()->route('karyawan.recap.create', ['outlet' => $outlet->id])
            ->with('status', 'Pembukuan tersimpan. Terima kasih!')
            ->with('details', $entry->is_flagged ? ['Rekap ini akan ditinjau admin: '.$entry->flag_reason] : null);
    }

    /**
     * Barang aktif + stok tercatat outlet.
     *
     * @return Collection<int, array{item: StockItem, quantity: float}>
     */
    private function stockRows(Outlet $outlet): Collection
    {
        $levels = StockLevel::where('outlet_id', $outlet->id)->pluck('quantity', 'stock_item_id');

        return StockItem::active()->ordered()->get()
            ->map(fn (StockItem $item) => ['item' => $item, 'quantity' => (float) ($levels[$item->id] ?? 0)]);
    }
}
