<?php

namespace App\Http\Controllers\Karyawan;

use App\Enums\StockLossType;
use App\Http\Controllers\Controller;
use App\Models\Employee;
use App\Models\StockLoss;
use App\Models\StockRequest;
use App\Services\Stok\Quantity;
use App\Services\Stok\StationLoss;
use App\Services\Stok\StationStock;
use App\Services\Stok\StationSupply;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Barang stasiun di portal karyawan lini berstasiun: permintaan ke gudang (StationSupply) dan
 * laporan rusak/terbuang (StationLoss).
 */
class SupplyController extends Controller
{
    public function index(Request $request): View
    {
        $employee = $this->stationEmployee($request);

        return view('karyawan.supply.index', [
            'requests' => StockRequest::with(['items.item', 'handler:id,name'])
                ->where('employee_id', $employee->id)->latest()->simplePaginate(20),
        ]);
    }

    public function create(Request $request, StationSupply $supply, StationStock $stock): View
    {
        $employee = $this->stationEmployee($request)->loadMissing('station');
        $last = StockRequest::with('items')->where('employee_id', $employee->id)->latest()->first();
        $items = $supply->itemsFor($employee);

        return view('karyawan.supply.create', [
            'employee' => $employee,
            'outlet' => $supply->outletFor($employee),
            'items' => $items,
            'balances' => $stock->balances($employee->station, $items->modelKeys()),
            'lastCount' => $stock->lastCount($employee->station),
            'whole' => $this->wholeQuantities($employee),
            // "Ulangi permintaan terakhir" mengisi form dengan jumlah pengajuan sebelumnya.
            'repeat' => $request->boolean('ulangi') && $last ? $last->items->pluck('quantity_requested', 'stock_item_id')->all() : [],
            'hasLast' => $last !== null,
        ]);
    }

    public function store(Request $request, StationSupply $supply): RedirectResponse
    {
        $employee = $this->stationEmployee($request);
        $data = $request->validate([
            'items' => ['required', 'array'],
            'items.*' => ['nullable', $this->quantityRule($employee), 'min:0', 'max:100000'],
            'note' => ['nullable', 'string', 'max:255'],
        ]);
        $supply->request($employee, $data['items'], $data['note'] ?? null);

        return redirect()->route('karyawan.supply.index')->with('status', 'Permintaan terkirim ke gudang (Disiapkan).');
    }

    public function cancel(Request $request, StockRequest $stockRequest, StationSupply $supply): RedirectResponse
    {
        $supply->cancel($stockRequest, $this->stationEmployee($request));

        return back()->with('status', 'Permintaan dibatalkan.');
    }

    /**
     * Form lapor barang rusak (Spoiled) / terbuang (Wasted) + laporan terakhir milik sendiri.
     */
    public function loss(Request $request, StationSupply $supply): View
    {
        $employee = $this->stationEmployee($request);

        return view('karyawan.supply.loss', [
            'employee' => $employee->loadMissing('station'),
            'items' => $supply->itemsFor($employee),
            'whole' => $this->wholeQuantities($employee),
            'recent' => StockLoss::with('item:id,name,unit')->where('employee_id', $employee->id)->latest()->limit(10)->get(),
        ]);
    }

    public function storeLoss(Request $request, StationLoss $losses, StationStock $stock): RedirectResponse
    {
        $employee = $this->stationEmployee($request);
        $data = $request->validate([
            'type' => ['required', Rule::enum(StockLossType::class)],
            'stock_item_id' => ['required', 'integer'],
            'quantity' => ['required', $this->quantityRule($employee), 'gt:0', 'max:100000'],
            'reason' => ['required', 'string', 'max:500'],
            'photo' => ['required', 'file', 'image', 'mimes:jpg,jpeg,png,webp', 'max:'.(int) config('absensi.photo_max_kb')],
        ], [
            'type.required' => 'Pilih Spoiled atau Wasted.',
            'stock_item_id.required' => 'Pilih barangnya.',
            'reason.required' => 'Tulis alasannya.',
            'photo.required' => 'Foto bukti wajib dilampirkan.',
            'photo.image' => 'File foto tidak terbaca. Ambil ulang foto dari kamera.',
            'photo.mimes' => 'File foto tidak terbaca. Ambil ulang foto dari kamera.',
            'photo.max' => 'Foto terlalu besar. Ambil ulang dengan kualitas lebih rendah.',
        ]);
        $type = StockLossType::from($data['type']);
        // Tetap disimpan walau melebihi perkiraan sisa stasiun, tetapi karyawan diberi tahu.
        $balance = $stock->balance($employee->station, (int) $data['stock_item_id']);
        $loss = $losses->report($employee, (int) $data['stock_item_id'], $type, (float) $data['quantity'], $data['reason'], $request->file('photo'));
        $warning = $loss->quantity > $balance
            ? ['Jumlah melebihi perkiraan sisa stasiun ('.Quantity::format($balance).' '.$loss->item->unit.'). Pastikan barangnya sudah diminta lewat aplikasi.']
            : null;

        return redirect()->route('karyawan.supply.loss')->with('status', "Laporan {$type->label()} terkirim.")->with('details', $warning);
    }

    /**
     * Hitung sisa stasiun hari kerja ini (sekali per stasiun per hari). Sesudah dikirim: ringkasan pemakaian.
     */
    public function count(Request $request, StationStock $stock): View
    {
        $employee = $this->stationEmployee($request)->loadMissing('station');
        $date = $stock->workDate($employee);
        $items = $stock->itemsToCount($employee);

        return view('karyawan.supply.count', [
            'employee' => $employee,
            'date' => $date,
            'count' => $stock->countOn($employee->station, $date),
            'items' => $items,
            'balances' => $stock->balances($employee->station, $items->modelKeys()),
            'lastCount' => $stock->lastCount($employee->station),
            'whole' => $this->wholeQuantities($employee),
        ]);
    }

    public function storeCount(Request $request, StationStock $stock): RedirectResponse
    {
        $employee = $this->stationEmployee($request);
        $data = $request->validate([
            'closing' => ['required', 'array'],
            'closing.*' => ['nullable', $this->quantityRule($employee), 'min:0', 'max:100000'],
        ]);
        $stock->submit($employee, $data['closing']);

        return redirect()->route('karyawan.supply.count')->with('status', 'Sisa stasiun tersimpan.');
    }

    /**
     * Lini Tiada Tara: jumlah barang hanya bilangan bulat (BusinessLine::wholeQuantities).
     */
    private function wholeQuantities(Employee $employee): bool
    {
        return (bool) $employee->businessLine?->wholeQuantities();
    }

    private function quantityRule(Employee $employee): string
    {
        return $this->wholeQuantities($employee) ? 'integer' : 'numeric';
    }

    /**
     * Hanya karyawan yang punya stasiun (lini berstasiun); karyawan Degan tidak punya menu ini.
     */
    private function stationEmployee(Request $request): Employee
    {
        $employee = $request->user('employee');
        abort_if($employee->station_id === null, 403);

        return $employee;
    }
}
