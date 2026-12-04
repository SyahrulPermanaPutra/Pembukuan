<?php

namespace App\Http\Controllers\Karyawan;

use App\Enums\StockMovementType;
use App\Enums\StockTransferStatus;
use App\Http\Controllers\Controller;
use App\Http\Controllers\Karyawan\Concerns\SelectsStockOutlet;
use App\Http\Requests\Karyawan\StoreStockMovementRequest;
use App\Models\Outlet;
use App\Models\StockItem;
use App\Models\StockLevel;
use App\Models\StockMovement;
use App\Models\StockTransfer;
use App\Services\Stok\CountSchedule;
use App\Services\Stok\DeganDailyRecap;
use App\Services\Stok\ShoppingList;
use App\Services\Stok\StockLedger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\View\View;

/**
 * Stok outlet di portal karyawan (PIC): ringkasan dan barang masuk. Pemakaian diisi petugas di form rekap shift.
 */
class StockController extends Controller
{
    use SelectsStockOutlet;

    public function index(Request $request): View
    {
        $outlet = $this->stockOutlet($request);

        return view('karyawan.stock.index', [
            'outlet' => $outlet,
            'levels' => $this->levels($outlet),
            'incoming' => StockTransfer::with(['fromOutlet', 'items.item', 'sender'])
                ->where('to_outlet_id', $outlet->id)->where('status', StockTransferStatus::Sent)->latest('sent_at')->get(),
            'today' => StockMovement::with(['item', 'employee', 'outletShift'])
                ->where('outlet_id', $outlet->id)->whereDate('created_at', today())
                ->whereIn('type', [StockMovementType::In, StockMovementType::Usage])->latest()->get(),
            'isCountDay' => app(CountSchedule::class)->isOpen($outlet),
            'countedThisWeek' => app(CountSchedule::class)->isDone($outlet),
            'employee' => $request->user('employee'),
        ]);
    }

    public function create(Request $request, StockLedger $ledger, string $type): View
    {
        $outlet = $this->stockOutlet($request);

        return view('karyawan.stock.movement', [
            'type' => StockMovementType::from($type),
            'outlet' => $outlet,
            'shifts' => $outlet->shifts()->get(['id', 'label']),
            'currentShiftId' => $ledger->shiftFor($outlet, $request->user('employee'), today()),
            'levels' => $this->levels($outlet),
            'dates' => collect(range(0, max(0, (int) config('stok.backdate_days'))))->map(fn (int $d) => today()->subDays($d)),
        ]);
    }

    public function store(StoreStockMovementRequest $request, StockLedger $ledger, string $type): RedirectResponse
    {
        $type = StockMovementType::from($type);
        $outlet = Outlet::findOrFail($request->integer('outlet_id'));
        $count = $ledger->record($outlet, $type, Carbon::parse($request->validated('date')), $request->validated('items'), $request->user('employee'), $request->validated('note'), $request->validated('outlet_shift_id') ? (int) $request->validated('outlet_shift_id') : null);

        return redirect()->route('karyawan.stock.index', ['outlet' => $outlet->id])
            ->with('status', "{$type->label()} {$count} barang tersimpan.");
    }

    /**
     * Rekap sisa degan Putih/Ijo semua outlet + daftar refill, siap disalin/dikirim ke WhatsApp (PIC semua outlet saja).
     */
    public function deganRecap(Request $request, DeganDailyRecap $recap): View
    {
        abort_unless($recap->allowedFor($request->user('employee')), 403, 'Rekap degan hanya untuk PIC semua outlet.');

        return view('karyawan.stock.degan-recap', [
            'outlet' => $this->stockOutlet($request),
            'text' => $recap->text($recap->rows(), now()),
        ]);
    }

    /**
     * Rekomendasi belanja Senin outlet ini (hanya baca).
     */
    public function shopping(Request $request, ShoppingList $shoppingList): View
    {
        $outlet = $this->stockOutlet($request);

        return view('karyawan.stock.shopping', ['outlet' => $outlet, 'list' => $shoppingList->forOutlet($outlet)]);
    }

    public function destroy(Request $request, StockMovement $stockMovement, StockLedger $ledger): RedirectResponse
    {
        $ledger->cancel($stockMovement, $request->user('employee'));

        return back()->with('status', 'Catatan dibatalkan.');
    }

    /**
     * Saldo semua barang aktif di outlet (barang tanpa baris saldo dianggap 0).
     *
     * @return Collection<int, array{item: StockItem, level: ?StockLevel}>
     */
    private function levels(Outlet $outlet): Collection
    {
        $levels = StockLevel::where('outlet_id', $outlet->id)->get()->keyBy('stock_item_id');

        return StockItem::active()->ordered()->get()
            ->map(fn (StockItem $item) => ['item' => $item, 'level' => $levels->get($item->id)]);
    }
}
