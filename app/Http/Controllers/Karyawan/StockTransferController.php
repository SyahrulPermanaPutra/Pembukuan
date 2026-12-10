<?php

namespace App\Http\Controllers\Karyawan;

use App\Enums\StockTransferStatus;
use App\Http\Controllers\Controller;
use App\Http\Controllers\Karyawan\Concerns\SelectsStockOutlet;
use App\Http\Requests\Karyawan\StoreStockTransferRequest;
use App\Models\Outlet;
use App\Models\StockItem;
use App\Models\StockLevel;
use App\Models\StockTransfer;
use App\Services\Stok\StockLedger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Perpindahan barang antar outlet: kirim dari outlet ini, terima di outlet tujuan.
 */
class StockTransferController extends Controller
{
    use SelectsStockOutlet;

    public function create(Request $request): View
    {
        $outlet = $this->stockOutlet($request);
        $levels = StockLevel::where('outlet_id', $outlet->id)->pluck('quantity', 'stock_item_id');

        return view('karyawan.stock.transfer', [
            'outlet' => $outlet,
            'destinations' => Outlet::active()->forLine($outlet->business_line_id)->ordered()->whereKeyNot($outlet->id)->pluck('name', 'id'),
            'items' => StockItem::active()->forLine($outlet)->ordered()->get(),
            'stock' => $levels,
            'recent' => StockTransfer::with(['fromOutlet', 'toOutlet', 'items.item', 'sender'])
                ->where(fn ($q) => $q->where('from_outlet_id', $outlet->id)->orWhere('to_outlet_id', $outlet->id))
                ->latest('sent_at')->limit(15)->get(),
            'employee' => $request->user('employee'),
        ]);
    }

    public function store(StoreStockTransferRequest $request, StockLedger $ledger): RedirectResponse
    {
        $from = Outlet::findOrFail($request->integer('from_outlet_id'));
        $to = Outlet::findOrFail($request->integer('to_outlet_id'));
        $ledger->sendTransfer($from, $to, $request->validated('items'), $request->user('employee'), $request->validated('note'));

        return redirect()->route('karyawan.stock.transfers', ['outlet' => $from->id])
            ->with('status', "Barang dikirim ke {$to->name}. Stok bertambah di sana setelah penerima mengonfirmasi.");
    }

    public function receive(Request $request, StockTransfer $stockTransfer, StockLedger $ledger): RedirectResponse
    {
        $ledger->receiveTransfer($stockTransfer, $request->user('employee'));

        return back()->with('status', 'Transfer diterima, stok outlet bertambah.');
    }

    public function cancel(Request $request, StockTransfer $stockTransfer, StockLedger $ledger): RedirectResponse
    {
        abort_unless($stockTransfer->status === StockTransferStatus::Sent, 404);
        $ledger->cancelTransfer($stockTransfer, $request->user('employee'));

        return back()->with('status', 'Transfer dibatalkan, stok kembali ke outlet asal.');
    }
}
