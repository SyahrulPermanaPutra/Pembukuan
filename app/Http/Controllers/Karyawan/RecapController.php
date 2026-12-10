<?php

namespace App\Http\Controllers\Karyawan;

use App\Enums\StockMovementType;
use App\Http\Controllers\Controller;
use App\Http\Requests\Karyawan\StoreRecapRequest;
use App\Models\BookkeepingEntry;
use App\Models\BookkeepingEntryEmployee;
use App\Models\BusinessLine;
use App\Models\Employee;
use App\Models\Outlet;
use App\Models\StockItem;
use App\Models\StockLevel;
use App\Models\StockMovement;
use App\Services\Kasir\PosSales;
use App\Services\Kasir\RecapShiftResolver;
use App\Services\Kasir\RecapSubmission;
use App\Services\Stok\AutoUsage;
use Carbon\CarbonImmutable;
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
    public function create(Request $request, RecapShiftResolver $resolver, RecapSubmission $recaps, PosSales $posSales, AutoUsage $autoUsage): View
    {
        $employee = $request->user('employee');
        // Hanya outlet lini bisnis karyawan (portal Degan tidak menampilkan outlet lini Cafe, dst.).
        $outlets = Outlet::active()->forLine($employee->business_line_id)->ordered()->get(['id', 'business_line_id', 'name', 'code', 'latitude', 'longitude', 'pos_outlet_id']);
        $outletId = (int) old('outlet_id', $request->integer('outlet') ?: $employee->currentOutletId());
        $outlet = $outlets->firstWhere('id', $outletId) ?? $outlets->first();
        abort_if($outlet === null, 404);

        $statuses = $resolver->shiftStatuses($outlet);
        $open = $resolver->openShifts($outlet);
        $selectedKey = old('shift_key', $request->query('shift'));
        $selected = collect($open)->first(fn (array $o) => $o['shift']->id.'|'.$o['date'] === $selectedKey) ?? ($open[0] ?? null);
        $scheduled = $selected ? $recaps->scheduledFor($selected['shift']->id, $selected['date']) : collect();
        // Rekan dipilih dari dropdown: karyawan aktif lini bisnis outlet + yang terjadwal, tanpa diri sendiri.
        // array = total dari POS, string = alasan gagal, null = outlet tidak terhubung POS.
        $pos = $selected && PosSales::isEnabledFor($outlet) ? $posSales->preview($outlet, $selected['shift'], $selected['date']) : null;
        // Terpakai barang otomatis sejauh ini menurut shift POS (dicatat ulang dari POS saat rekap dikirim).
        $autoUsed = $selected && is_array($pos) ? $autoUsage->forShift($outlet, CarbonImmutable::parse($selected['date']), $pos['items']) : [];
        $staffOptions = Employee::active()->forLine($outlet->business_line_id)->orderBy('code')->get(['id', 'code', 'name'])
            ->merge($scheduled)->unique('id')
            ->reject(fn (Employee $e) => $e->id === $employee->id)
            ->sortBy('code')->values();

        return view('karyawan.recap', [
            'employee' => $employee,
            'outlet' => $outlet,
            'outlets' => $outlets,
            'statuses' => $statuses,
            'selected' => $selected,
            'scheduled' => $scheduled,
            'pos' => $pos,
            'coworkers' => $scheduled->filter(fn ($e) => $staffOptions->contains('id', $e->id))->values(),
            'staffOptions' => $staffOptions,
            'receiptFields' => BookkeepingEntry::RECEIPT_FIELDS,
            // Barang pemakaian otomatis (dari POS) tetap tampil, tetapi tidak diinput.
            // physical = kolom Fisik info saja (Cup, Cup Teh, Yakult, Madu), tidak mengubah stok.
            // pack = isi 1 slop: Fisik wajib diisi sisa slop terbuka di meja (Cup).
            'usageItems' => $selected ? $stock = $this->stockRows($outlet)->map(fn (array $row) => $row + [
                'auto' => AutoUsage::covers($row['item'], $outlet),
                'auto_used' => $autoUsed[$row['item']->id] ?? null,
                'physical' => in_array($row['item']->name, config('stok.recap_physical_info'), true) || isset(config('stok.recap_physical_pack')[$row['item']->name]),
                'pack' => config('stok.recap_physical_pack')[$row['item']->name] ?? null,
                // required = Terpakai wajib diisi (Degan Utuh); barang otomatis POS tidak diinput.
                'required' => $row['item']->recap_usage_required && ! AutoUsage::covers($row['item'], $outlet),
            ]) : collect(),
            // Lini Degan: stok di form rekap tampil bulat (tanpa desimal).
            'wholeStock' => $outlet->business_line_id === BusinessLine::defaultId(),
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

    /**
     * Rincian satu rekap (untuk disalin ulang ke buku). Hanya untuk petugas rekap itu.
     */
    public function show(Request $request, BookkeepingEntry $entry): View
    {
        abort_unless($entry->participants()->where('employee_id', $request->user('employee')->id)->exists(), 404);
        $entry->load(['outlet:id,name', 'outletShift:id,label', 'submitter:id,code', 'participants.employee:id,code,name']);

        // Pemakaian & hitung fisik yang diinput lewat rekap shift ini (pemakaian otomatis POS tidak terikat shift).
        $movements = StockMovement::query()->with('item:id,name,unit')
            ->where('outlet_id', $entry->outlet_id)->where('outlet_shift_id', $entry->outlet_shift_id)
            ->whereDate('movement_date', $entry->entry_date)->where('is_automatic', false)->whereNull('stock_count_id')
            ->whereIn('type', [StockMovementType::Usage, StockMovementType::Count])->orderBy('id')->get();

        return view('karyawan.recap-show', [
            'entry' => $entry,
            'receiptFields' => BookkeepingEntry::RECEIPT_FIELDS,
            'usage' => $movements->where('type', StockMovementType::Usage)->values(),
            'counts' => $movements->where('type', StockMovementType::Count)->values(),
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
            $request->waste(),
        );

        return redirect()->route('karyawan.recap.create', ['outlet' => $outlet->id])
            ->with('status', 'Pembukuan tersimpan. Terima kasih!')
            ->with('details', $entry->flag_reason ? ['Rekap ini akan ditinjau admin: '.$entry->flag_reason] : null);
    }

    /**
     * Barang aktif + stok tercatat outlet.
     *
     * @return Collection<int, array{item: StockItem, quantity: float}>
     */
    private function stockRows(Outlet $outlet): Collection
    {
        $levels = StockLevel::where('outlet_id', $outlet->id)->pluck('quantity', 'stock_item_id');

        return StockItem::active()->forLine($outlet)->ordered()->get()
            ->map(fn (StockItem $item) => ['item' => $item, 'quantity' => (float) ($levels[$item->id] ?? 0)]);
    }
}
