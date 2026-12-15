<?php

namespace App\Services\Stok;

use App\Enums\StockRequestStatus;
use App\Models\AuditLog;
use App\Models\Employee;
use App\Models\Outlet;
use App\Models\StockItem;
use App\Models\StockRequest;
use App\Models\User;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Permintaan barang stasiun ke gudang (hanya lini berstasiun: Cafe Tiada Tara, Rubana; Degan tidak memakai ini).
 *  - Karyawan stasiun mengajukan barang milik stasiunnya (station_stock_item). Status langsung Disiapkan.
 *    Tiap pengajuan terpisah walau barang & shift sama; pengaju = penerima.
 *  - Karyawan boleh membatalkan pengajuannya selama masih Disiapkan.
 *  - Staff gudang (manajer dengan akses lini itu) menyerahkan: jumlah diberikan bisa diubah. Status jadi
 *    Diterima (semua >= diminta), Kosong (semua 0), atau Diterima Sebagian. Stok gudang berkurang sebanyak yang diberikan
 *    (StockLedger::issueToStation, tidak boleh melebihi stok tercatat).
 */
class StationSupply
{
    public function __construct(private readonly StockLedger $ledger) {}

    /**
     * Barang yang boleh diminta karyawan ini (barang aktif stasiunnya).
     *
     * @return Collection<int, StockItem>
     */
    public function itemsFor(Employee $employee): Collection
    {
        return StockItem::query()->active()->ordered()
            ->whereHas('stations', fn ($q) => $q->whereKey($employee->station_id))
            ->get();
    }

    /**
     * Gudang tempat karyawan meminta: outlet tempat ia bekerja hari ini (lini berstasiun punya 1 outlet = 1 gudang).
     */
    public function outletFor(Employee $employee): ?Outlet
    {
        $outletId = $employee->currentOutletId();

        return $outletId ? Outlet::query()->forLine($employee->business_line_id)->find($outletId) : null;
    }

    /**
     * @param  array<int|string, mixed>  $quantities  stock_item_id => jumlah (kosong/0 dilewati)
     */
    public function request(Employee $employee, array $quantities, ?string $note = null): StockRequest
    {
        $outlet = $this->outletFor($employee);
        if ($employee->station_id === null || $outlet === null) {
            throw ValidationException::withMessages(['items' => 'Kamu belum punya stasiun atau outlet. Hubungi admin.']);
        }

        $clean = [];
        foreach ($quantities as $itemId => $qty) {
            if ($qty === null || $qty === '' || (is_numeric($qty) && (float) $qty == 0)) {
                continue;
            }
            if (! is_numeric($qty) || $qty < 0) {
                throw ValidationException::withMessages(['items' => 'Jumlah harus berupa angka positif.']);
            }
            $clean[(int) $itemId] = round((float) $qty, 2);
        }
        if ($clean === []) {
            throw ValidationException::withMessages(['items' => 'Isi jumlah minimal satu barang.']);
        }
        $allowed = $this->itemsFor($employee)->modelKeys();
        if (array_diff(array_keys($clean), $allowed) !== []) {
            throw ValidationException::withMessages(['items' => 'Ada barang yang bukan milik stasiunmu atau sudah nonaktif.']);
        }

        return DB::transaction(function () use ($employee, $outlet, $clean, $note) {
            $request = StockRequest::create([
                'outlet_id' => $outlet->id,
                'station_id' => $employee->station_id,
                'employee_id' => $employee->id,
                'outlet_shift_id' => $this->ledger->shiftFor($outlet, $employee, today()),
                'request_date' => today()->toDateString(),
                'status' => StockRequestStatus::Prepared,
                'note' => $note !== null && trim($note) !== '' ? trim($note) : null,
            ]);
            foreach ($clean as $itemId => $qty) {
                $request->items()->create(['stock_item_id' => $itemId, 'quantity_requested' => $qty]);
            }
            AuditLog::record('stock_request_created', "stock_request:{$request->id}", count($clean).' barang');

            return $request;
        });
    }

    public function cancel(StockRequest $request, Employee $employee): void
    {
        abort_unless($request->employee_id === $employee->id, 403);

        DB::transaction(function () use ($request) {
            $locked = StockRequest::whereKey($request->id)->lockForUpdate()->firstOrFail();
            if (! $locked->isOpen()) {
                throw ValidationException::withMessages(['request' => 'Permintaan sudah diproses gudang, tidak bisa dibatalkan.']);
            }
            $locked->update(['status' => StockRequestStatus::Cancelled, 'cancelled_at' => now()]);
            AuditLog::record('stock_request_cancelled', "stock_request:{$locked->id}");
        });
    }

    /**
     * Gudang mencentang penyerahan.
     *
     * @param  array<int|string, mixed>  $given  stock_item_id => jumlah diberikan (kosong = 0)
     */
    public function handOver(StockRequest $request, array $given, User $handler): StockRequestStatus
    {
        abort_unless($handler->canViewBusinessLine((int) $request->outlet->business_line_id), 403);

        return DB::transaction(function () use ($request, $given, $handler) {
            $locked = StockRequest::with(['items', 'outlet', 'station', 'employee'])->whereKey($request->id)->lockForUpdate()->firstOrFail();
            if (! $locked->isOpen()) {
                throw ValidationException::withMessages(['request' => 'Permintaan ini sudah diproses atau dibatalkan.']);
            }

            $quantities = [];
            foreach ($locked->items as $line) {
                $qty = $given[$line->stock_item_id] ?? 0;
                if ($qty === null || $qty === '') {
                    $qty = 0;
                }
                if (! is_numeric($qty) || $qty < 0) {
                    throw ValidationException::withMessages(['given' => 'Jumlah diberikan harus berupa angka 0 atau lebih.']);
                }
                $quantities[$line->stock_item_id] = round((float) $qty, 2);
            }

            $this->ledger->issueToStation($locked, $quantities, $handler);
            foreach ($locked->items as $line) {
                $line->update(['quantity_given' => $quantities[$line->stock_item_id]]);
            }

            $status = match (true) {
                array_sum($quantities) == 0 => StockRequestStatus::Empty,
                $locked->items->every(fn ($line) => $quantities[$line->stock_item_id] >= $line->quantity_requested) => StockRequestStatus::Received,
                default => StockRequestStatus::Partial,
            };
            $locked->update(['status' => $status, 'handed_by' => $handler->id, 'handed_at' => now()]);
            AuditLog::record('stock_request_handed', "stock_request:{$locked->id}", $status->label());

            return $status;
        });
    }
}
