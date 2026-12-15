<?php

namespace App\Services\Stok;

use App\Enums\StockEditAction;
use App\Enums\StockMovementType;
use App\Enums\StockTransferStatus;
use App\Models\AuditLog;
use App\Models\Employee;
use App\Models\Outlet;
use App\Models\OutletShift;
use App\Models\ScheduleSlot;
use App\Models\StockCount;
use App\Models\StockEdit;
use App\Models\StockItem;
use App\Models\StockLevel;
use App\Models\StockMovement;
use App\Models\StockRequest;
use App\Models\StockTransfer;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Semua perubahan stok lewat kelas ini: setiap perubahan saldo (stock_levels) selalu
 * disertai baris buku stok (stock_movements) dalam satu transaksi.
 *
 * Aturan:
 *  - Karyawan hanya boleh mengubah stok outlet yang menjadi tanggung jawabnya (OutletRole::StockKeeper),
 *    kecuali pemakaian & hitung fisik harian dari form rekap shift (recordShiftUsage, recordDailyCount) oleh petugas shift.
 *  - Transfer keluar tidak boleh melebihi stok yang tercatat; pemakaian dari rekap boleh minus (jadi peringatan rekap).
 *  - Transfer: stok asal berkurang saat dikirim, stok tujuan bertambah saat diterima oleh
 *    penanggung jawab outlet tujuan (bukan pengirimnya sendiri).
 *  - Opname: stok disetel ke hasil hitung fisik; selisihnya dicatat sebagai pergerakan "count".
 *  - Setiap pergerakan dari karyawan menyimpan shift-nya (outlet_shift_id) agar selisih bisa ditelusuri.
 *  - Barang pemakaian otomatis (config stok.auto_usage) hanya dicatat sistem dari penjualan POS
 *    per shift saat rekap dikirim (recordShiftAutomaticUsage), bukan oleh PIC; boleh membuat saldo minus
 *    (tanda barang masuk belum dicatat).
 *  - PIC boleh menyetel stok (adjustByKeeper) dan membatalkan catatannya (cancel); keduanya selalu
 *    membuat StockEdit agar admin diberi tahu.
 */
class StockLedger
{
    /**
     * Catat barang masuk atau pemakaian untuk beberapa barang sekaligus.
     *
     * @param  array<int|string, float|int|string|null>  $quantities  stock_item_id => jumlah (kosong/0 dilewati)
     * @param  int|null  $outletShiftId  shift saat barang dipakai/diterima; kosong = ditebak dari jadwal & jam
     * @return int jumlah baris yang dicatat
     */
    public function record(Outlet $outlet, StockMovementType $type, CarbonInterface $date, array $quantities, Employee|User $actor, ?string $note = null, ?int $outletShiftId = null): int
    {
        abort_unless(in_array($type, [StockMovementType::In, StockMovementType::Usage], true), 422);
        $this->ensureKeeper($actor, $outlet);
        $quantities = $this->cleanQuantities($quantities, $outlet);
        if ($quantities === []) {
            throw ValidationException::withMessages(['items' => 'Isi jumlah minimal satu barang.']);
        }
        if ($outletShiftId !== null && ! $outlet->shifts()->whereKey($outletShiftId)->exists()) {
            throw ValidationException::withMessages(['outlet_shift_id' => 'Shift tidak dikenal untuk outlet ini.']);
        }
        $shiftId = $outletShiftId ?? $this->shiftFor($outlet, $actor, $date);

        return DB::transaction(function () use ($outlet, $type, $date, $quantities, $actor, $note, $shiftId) {
            $levels = $this->lockLevels($outlet, array_keys($quantities));
            $sign = $type === StockMovementType::Usage ? -1 : 1;

            if ($type === StockMovementType::Usage) {
                $this->ensureNotAutomatic($outlet, $levels);
                $this->ensureUsageNotRecorded($outlet, $date, $shiftId);
                $this->ensureEnough($levels, $quantities);
            }

            foreach ($quantities as $itemId => $qty) {
                $this->move($levels[$itemId], $type, $sign * $qty, $date, $actor, ['note' => $note, 'outlet_shift_id' => $shiftId]);
            }
            AuditLog::record("stock_{$type->value}", "outlet:{$outlet->id}", count($quantities).' barang');

            return count($quantities);
        });
    }

    /**
     * Pemakaian satu shift dari form rekap pembukuan: diisi petugas shift (bukan hanya PIC).
     * Saldo boleh minus (mis. barang masuk belum dicatat PIC); barang yang jadi minus dikembalikan
     * untuk peringatan rekap. Dipanggil di dalam transaksi rekap.
     *
     * @param  array<int|string, float|int|string|null>  $quantities  stock_item_id => jumlah (kosong/0 dilewati)
     * @return list<string> barang yang saldonya jadi minus, mis. "Gula (-2 kg)"
     */
    public function recordShiftUsage(Outlet $outlet, CarbonInterface $date, int $outletShiftId, array $quantities, Employee $actor): array
    {
        $quantities = $this->cleanQuantities($quantities, $outlet);
        if ($quantities === []) {
            return [];
        }

        return DB::transaction(function () use ($outlet, $date, $outletShiftId, $quantities, $actor) {
            $levels = $this->lockLevels($outlet, array_keys($quantities));
            $this->ensureNotAutomatic($outlet, $levels);
            $this->ensureUsageNotRecorded($outlet, $date, $outletShiftId);

            $negative = [];
            foreach ($quantities as $itemId => $qty) {
                $level = $levels[$itemId];
                $this->move($level, StockMovementType::Usage, -$qty, $date, $actor, ['note' => 'Rekap shift', 'outlet_shift_id' => $outletShiftId]);
                if ($level->quantity < 0) {
                    $negative[] = "{$level->item->name} (".Quantity::format($level->quantity)." {$level->item->unit})";
                }
            }
            AuditLog::record('stock_usage', "outlet:{$outlet->id}", count($quantities).' barang · rekap shift');

            return $negative;
        });
    }

    /**
     * Minus: barang rusak/busuk/menyusut karena penyimpanan (can_waste) satu shift dari kolom Minus form rekap,
     * terpisah dari pemakaian agar owner bisa melihat berapa yang terbuang. Tanpa alasan/foto. Berlaku juga untuk
     * barang otomatis POS (POS tidak tahu barang rusak). Saldo boleh minus. Dipanggil di dalam transaksi rekap.
     *
     * @param  array<int|string, float|int|string|null>  $quantities  stock_item_id => jumlah (kosong/0 dilewati)
     * @return array{0: list<string>, 1: list<string>} [barang yang saldonya jadi minus, ringkasan mis. "Degan 2 butir"]
     */
    public function recordShiftWaste(Outlet $outlet, CarbonInterface $date, int $outletShiftId, array $quantities, Employee $actor): array
    {
        $quantities = $this->cleanQuantities($quantities, $outlet);
        if ($quantities === []) {
            return [[], []];
        }
        $allowed = StockItem::where('can_waste', true)->whereKey(array_keys($quantities))->pluck('id')->all();
        if (count($allowed) !== count($quantities)) {
            throw ValidationException::withMessages(['waste' => 'Ada barang yang tidak punya kolom Minus.']);
        }

        return DB::transaction(function () use ($outlet, $date, $outletShiftId, $quantities, $actor) {
            $levels = $this->lockLevels($outlet, array_keys($quantities));
            $negative = [];
            $summary = [];
            foreach ($quantities as $itemId => $qty) {
                $level = $levels[$itemId];
                $this->move($level, StockMovementType::Waste, -$qty, $date, $actor, ['note' => 'Minus rusak/susut (rekap shift)', 'outlet_shift_id' => $outletShiftId]);
                $summary[] = "{$level->item->name} ".Quantity::format($qty)." {$level->item->unit}";
                if ($level->quantity < 0) {
                    $negative[] = "{$level->item->name} (".Quantity::format($level->quantity)." {$level->item->unit})";
                }
            }
            AuditLog::record('stock_waste', "outlet:{$outlet->id}", implode(', ', $summary));

            return [$negative, $summary];
        });
    }

    /**
     * Hitung fisik harian barang daily_count (degan) dari form rekap, opsional dan hanya bila ada arahan
     * owner/admin/PIC. Stok disetel ke jumlah fisik; selisihnya dicatat sebagai pergerakan "count"
     * (bukan pemakaian). Dipanggil sesudah pemakaian shift dicatat.
     *
     * @param  array<int|string, float|int|string|null>  $physical  stock_item_id => jumlah fisik (kosong dilewati)
     * @return int jumlah barang yang dihitung
     */
    public function recordDailyCount(Outlet $outlet, CarbonInterface $date, int $outletShiftId, array $physical, Employee $actor): int
    {
        $physical = array_filter($physical, fn ($qty) => $qty !== null && $qty !== '');
        if ($physical === []) {
            return 0;
        }
        foreach ($physical as $qty) {
            if (! is_numeric($qty) || $qty < 0) {
                throw ValidationException::withMessages(['daily_count' => 'Jumlah hitung fisik harus angka 0 atau lebih.']);
            }
        }
        $allowed = StockItem::active()->forLine($outlet)->where('daily_count', true)->whereKey(array_keys($physical))->pluck('id')->all();
        if (count($allowed) !== count($physical)) {
            throw ValidationException::withMessages(['daily_count' => 'Ada barang yang tidak bisa dihitung fisik harian.']);
        }

        return DB::transaction(function () use ($outlet, $date, $outletShiftId, $physical, $actor) {
            $levels = $this->lockLevels($outlet, array_map('intval', array_keys($physical)));
            foreach ($physical as $itemId => $qty) {
                $level = $levels[(int) $itemId];
                // Selalu dicatat (walau selisih 0): jadi catatan sisa sistem vs fisik dan penanda hitung hari itu.
                $this->move($level, StockMovementType::Count, round((float) $qty - $level->quantity, 2), $date, $actor, [
                    'note' => 'Hitung fisik harian (rekap shift) · sistem '.Quantity::format($level->quantity).' → fisik '.Quantity::format((float) $qty),
                    'outlet_shift_id' => $outletShiftId,
                ]);
            }
            AuditLog::record('stock_daily_count', "outlet:{$outlet->id}", count($physical).' barang');

            return count($physical);
        });
    }

    /**
     * Pemakaian otomatis satu shift dari penjualan shift POS-nya, dicatat saat rekap dikirim (di dalam transaksi rekap).
     * Saldo boleh minus.
     *
     * @param  array<int, float>  $quantities  stock_item_id => jumlah (0 dilewati)
     * @return list<string> barang yang saldonya jadi minus, mis. "Cup (-2 pcs)"
     */
    public function recordShiftAutomaticUsage(Outlet $outlet, CarbonInterface $date, int $outletShiftId, array $quantities): array
    {
        $quantities = array_filter($quantities, fn (float $qty) => $qty > 0);
        if ($quantities === []) {
            return [];
        }

        return DB::transaction(function () use ($outlet, $date, $outletShiftId, $quantities) {
            $levels = $this->lockLevels($outlet, array_keys($quantities));
            $negative = [];
            foreach ($quantities as $itemId => $qty) {
                $level = $levels[$itemId];
                $this->move($level, StockMovementType::Usage, -$qty, $date, null, [
                    'note' => 'Dari penjualan POS (shift)', 'is_automatic' => true, 'outlet_shift_id' => $outletShiftId,
                ]);
                if ($level->quantity < 0) {
                    $negative[] = "{$level->item->name} (".Quantity::format($level->quantity)." {$level->item->unit})";
                }
            }
            AuditLog::record('stock_auto_usage', "outlet:{$outlet->id}", $date->toDateString().' · shift · '.count($quantities).' barang');

            return $negative;
        });
    }

    /**
     * Batalkan catatan barang masuk/pemakaian milik karyawan sendiri pada hari yang sama,
     * selama outlet belum opname sesudahnya.
     */
    public function cancel(StockMovement $movement, Employee $employee): void
    {
        $allowed = in_array($movement->type, [StockMovementType::In, StockMovementType::Usage], true)
            && $movement->employee_id === $employee->id
            && $movement->created_at->isToday()
            && $employee->isStockKeeperAt($movement->outlet_id);
        if (! $allowed) {
            throw ValidationException::withMessages(['stock' => 'Catatan ini tidak bisa dibatalkan.']);
        }
        $this->reverse($movement, 'stock_cancelled', keeper: $employee);
    }

    /**
     * Admin menghapus catatan barang masuk/pemakaian (mis. double input) kapan pun,
     * selama outlet belum opname sesudahnya. Stok dikembalikan seperti sebelum catatan dibuat.
     */
    public function deleteByAdmin(StockMovement $movement, User $admin, string $reason): void
    {
        if (! in_array($movement->type, [StockMovementType::In, StockMovementType::Usage, StockMovementType::Waste], true)) {
            throw ValidationException::withMessages(['stock' => 'Hanya catatan barang masuk, pemakaian, atau rusak/susut yang bisa dihapus.']);
        }

        $this->reverse($movement, 'stock_deleted', "{$movement->item->name} {$movement->movement_date->toDateString()} · {$reason}");
    }

    /**
     * Hapus catatan dan kembalikan saldonya, dalam satu transaksi.
     */
    private function reverse(StockMovement $movement, string $auditAction, ?string $reason = null, ?Employee $keeper = null): void
    {
        if ($this->countedAfter($movement->outlet_id, $movement->stock_item_id, $movement->created_at)) {
            throw ValidationException::withMessages(['stock' => 'Outlet sudah opname setelah catatan ini dibuat.']);
        }

        DB::transaction(function () use ($movement, $auditAction, $reason, $keeper) {
            // Kunci & baca ulang: dua permintaan bersamaan (double tap) tidak boleh mengembalikan stok dua kali.
            $movement = StockMovement::whereKey($movement->id)->lockForUpdate()->first();
            if ($movement === null) {
                throw ValidationException::withMessages(['stock' => 'Catatan ini sudah dibatalkan.']);
            }
            $level = $this->lockLevels($movement->outlet, [$movement->stock_item_id])[$movement->stock_item_id];
            if ($level->quantity - $movement->quantity < 0) {
                throw ValidationException::withMessages(['stock' => 'Stok sudah terpakai, catatan barang masuk ini tidak bisa dibatalkan.']);
            }
            $before = $level->quantity;
            $level->update(['quantity' => round($before - $movement->quantity, 2)]);
            if ($keeper !== null) {
                $this->reportEdit($level, StockEditAction::Cancelled, $before, $keeper,
                    "{$movement->type->label()} ".Quantity::signed($movement->quantity)." {$level->item->unit} dicatat {$movement->created_at->format('H:i')}");
            }
            AuditLog::record($auditAction, "stock_movement:{$movement->id}", trim("{$movement->type->value} {$movement->quantity} {$reason}"));
            $movement->delete();
        });
    }

    /**
     * @param  array<int|string, float|int|string|null>  $quantities
     */
    public function sendTransfer(Outlet $from, Outlet $to, array $quantities, Employee $sender, ?string $note = null): StockTransfer
    {
        $this->ensureKeeper($sender, $from);
        if ($from->is($to)) {
            throw ValidationException::withMessages(['to_outlet_id' => 'Outlet tujuan harus berbeda dengan outlet asal.']);
        }
        if ($from->business_line_id !== $to->business_line_id) {
            throw ValidationException::withMessages(['to_outlet_id' => 'Transfer hanya ke outlet lini bisnis yang sama.']);
        }
        $quantities = $this->cleanQuantities($quantities, $from);
        if ($quantities === []) {
            throw ValidationException::withMessages(['items' => 'Isi jumlah minimal satu barang.']);
        }

        return DB::transaction(function () use ($from, $to, $quantities, $sender, $note) {
            $levels = $this->lockLevels($from, array_keys($quantities));
            $this->ensureEnough($levels, $quantities);

            $transfer = StockTransfer::create([
                'from_outlet_id' => $from->id, 'to_outlet_id' => $to->id, 'status' => StockTransferStatus::Sent,
                'note' => $note, 'sent_by' => $sender->id, 'sent_at' => now(),
            ]);
            $shiftId = $this->shiftFor($from, $sender, today());
            foreach ($quantities as $itemId => $qty) {
                $transfer->items()->create(['stock_item_id' => $itemId, 'quantity' => $qty]);
                $this->move($levels[$itemId], StockMovementType::TransferOut, -$qty, today(), $sender, [
                    'stock_transfer_id' => $transfer->id, 'note' => "Ke {$to->name}", 'outlet_shift_id' => $shiftId,
                ]);
            }
            AuditLog::record('stock_transfer_sent', "stock_transfer:{$transfer->id}", "{$from->name} → {$to->name}");

            return $transfer;
        });
    }

    public function receiveTransfer(StockTransfer $transfer, Employee $receiver): void
    {
        $this->closeTransfer($transfer, $receiver, StockTransferStatus::Received);
    }

    /**
     * Pengirim membatalkan transfer yang belum diterima; stok kembali ke outlet asal.
     */
    public function cancelTransfer(StockTransfer $transfer, Employee $employee): void
    {
        $this->closeTransfer($transfer, $employee, StockTransferStatus::Cancelled);
    }

    /**
     * Gudang menyerahkan barang permintaan stasiun: stok gudang (outlet) berkurang, tidak boleh melebihi stok tercatat.
     * Dipanggil StationSupply::handOver di dalam transaksinya.
     *
     * @param  array<int, float>  $given  stock_item_id => jumlah diberikan (0 dilewati)
     */
    public function issueToStation(StockRequest $request, array $given, User $handler): void
    {
        $given = array_filter($given, fn (float $qty) => $qty > 0);
        if ($given === []) {
            return;
        }

        DB::transaction(function () use ($request, $given, $handler) {
            $levels = $this->lockLevels($request->outlet, array_keys($given));
            $this->ensureEnough($levels, $given);
            foreach ($given as $itemId => $qty) {
                $this->move($levels[$itemId], StockMovementType::Issue, -$qty, today(), $handler, [
                    'note' => "Ke {$request->station->name} · {$request->employee->name}",
                    'outlet_shift_id' => $request->outlet_shift_id,
                    'station_id' => $request->station_id,
                    'stock_request_id' => $request->id,
                ]);
            }
        });
    }

    /**
     * Admin menyetel stok ke jumlah tertentu (stok awal / koreksi). Di lini berstasiun, koreksi oleh manajer
     * (staff gudang) dilaporkan ke owner lewat Edit Stok PIC, seperti edit oleh PIC di Degan.
     */
    public function adjust(StockLevel $level, float $quantity, User $admin, ?string $note = null): void
    {
        if ($quantity < 0) {
            throw ValidationException::withMessages(['quantity' => 'Stok tidak boleh minus.']);
        }

        DB::transaction(function () use ($level, $quantity, $admin, $note) {
            $locked = StockLevel::whereKey($level->id)->lockForUpdate()->firstOrFail();
            $before = $locked->quantity;
            $diff = round($quantity - $before, 2);
            if ($diff != 0) {
                $this->move($locked, StockMovementType::Adjustment, $diff, today(), $admin, ['note' => $note]);
                if (! $admin->isAdmin() && $locked->outlet->businessLine?->usesStations()) {
                    $this->reportEdit($locked, StockEditAction::Adjusted, $before, $admin, $note ?? '');
                }
            }
            AuditLog::record('stock_adjusted', "stock_level:{$level->id}", "{$before} → {$quantity}");
        });
    }

    /**
     * PIC menyetel stok satu barang outletnya ke jumlah sebenarnya, seperti adjust() milik admin,
     * tetapi wajib beralasan dan selalu dilaporkan ke admin.
     */
    public function adjustByKeeper(Outlet $outlet, StockItem $item, float $quantity, Employee $keeper, string $reason): void
    {
        $this->ensureKeeper($keeper, $outlet);
        if (! $item->is_active || $item->business_line_id !== $outlet->business_line_id) {
            throw ValidationException::withMessages(['stock' => 'Barang tidak dikenal atau sudah nonaktif.']);
        }
        if ($quantity < 0) {
            throw ValidationException::withMessages(['quantity' => 'Stok tidak boleh minus.']);
        }

        DB::transaction(function () use ($outlet, $item, $quantity, $keeper, $reason) {
            $level = $this->lockLevels($outlet, [$item->id])[$item->id];
            $before = $level->quantity;
            $diff = round($quantity - $before, 2);
            if ($diff == 0) {
                throw ValidationException::withMessages(['quantity' => 'Jumlah sama dengan stok tercatat, tidak ada yang diubah.']);
            }
            $this->move($level, StockMovementType::Adjustment, $diff, today(), $keeper, [
                'note' => $reason, 'outlet_shift_id' => $this->shiftFor($outlet, $keeper, today()),
            ]);
            $this->reportEdit($level, StockEditAction::Adjusted, $before, $keeper, $reason);
            AuditLog::record('stock_adjusted', "stock_level:{$level->id}", "{$before} → {$level->quantity}");
        });
    }

    /**
     * Pemberitahuan ke admin (menu Edit Stok PIC). Dipanggil sesudah saldo diubah, dalam transaksi yang sama.
     */
    private function reportEdit(StockLevel $level, StockEditAction $action, float $before, Employee|User $keeper, string $reason): void
    {
        StockEdit::create([
            'outlet_id' => $level->outlet_id, 'stock_item_id' => $level->stock_item_id,
            'employee_id' => $keeper instanceof Employee ? $keeper->id : null, 'user_id' => $keeper instanceof User ? $keeper->id : null,
            'action' => $action, 'quantity_before' => $before, 'quantity_after' => $level->quantity, 'reason' => $reason,
        ]);
    }

    /**
     * Simpan hasil stok opname. Semua barang aktif wajib dihitung, kecuali barang hitung fisik harian (degan).
     * Opname dilakukan pagi sebelum buka (Jumat pagi = stok akhir Kamis malam); pemakaian shift hari itu
     * baru tercatat sesudahnya lewat rekap, jadi otomatis mengurangi dari hasil hitung fisik.
     *
     * @param  array<int|string, float|int|string|null>  $physical  stock_item_id => jumlah fisik
     */
    public function submitCount(Outlet $outlet, CarbonInterface $date, array $physical, Employee|User $actor, ?string $note = null): StockCount
    {
        $this->ensureKeeper($actor, $outlet);
        $itemIds = StockItem::active()->weeklyCounted()->forLine($outlet)->pluck('id')->all();
        $missing = array_filter($itemIds, fn (int $id) => ! isset($physical[$id]) || $physical[$id] === '' || ! is_numeric($physical[$id]) || $physical[$id] < 0);
        if ($missing !== []) {
            throw ValidationException::withMessages(['items' => 'Isi jumlah fisik untuk semua barang (isi 0 bila habis).']);
        }
        if (StockCount::where('outlet_id', $outlet->id)->where('count_date', $date->toDateString())->exists()) {
            throw ValidationException::withMessages(['items' => 'Opname outlet ini untuk tanggal tersebut sudah dilakukan.']);
        }

        try {
            return $this->storeCount($outlet, $date, $physical, $actor, $note, $itemIds);
        } catch (UniqueConstraintViolationException) {
            // Dua orang mengirim opname outlet & tanggal yang sama bersamaan: yang kalah cepat dapat pesan jelas.
            throw ValidationException::withMessages(['items' => 'Opname outlet ini untuk tanggal tersebut sudah dilakukan.']);
        }
    }

    /**
     * @param  array<int|string, float|int|string|null>  $physical
     * @param  list<int>  $itemIds
     */
    private function storeCount(Outlet $outlet, CarbonInterface $date, array $physical, Employee|User $actor, ?string $note, array $itemIds): StockCount
    {
        return DB::transaction(function () use ($outlet, $date, $physical, $actor, $note, $itemIds) {
            $previous = StockCount::where('outlet_id', $outlet->id)->latest('id')->first();
            $usage = StockMovement::query()
                ->where('outlet_id', $outlet->id)->where('type', StockMovementType::Usage)
                ->when($previous, fn ($q) => $q->where('created_at', '>', $previous->created_at))
                ->groupBy('stock_item_id')->selectRaw('stock_item_id, -SUM(quantity) total')
                ->pluck('total', 'stock_item_id');

            $count = StockCount::create([
                'outlet_id' => $outlet->id, 'count_date' => $date->toDateString(), 'note' => $note,
                'employee_id' => $actor instanceof Employee ? $actor->id : null,
                'user_id' => $actor instanceof User ? $actor->id : null,
            ]);

            $levels = $this->lockLevels($outlet, $itemIds);
            foreach ($itemIds as $itemId) {
                $level = $levels[$itemId];
                $system = $level->quantity;
                $counted = round((float) $physical[$itemId], 2);
                $difference = round($counted - $system, 2);

                $count->items()->create([
                    'stock_item_id' => $itemId,
                    'usage_quantity' => round((float) ($usage[$itemId] ?? 0), 2),
                    'system_quantity' => $system,
                    'physical_quantity' => $counted,
                    'difference' => $difference,
                ]);
                if ($difference != 0) {
                    $this->move($level, StockMovementType::Count, $difference, $date, $actor, ['stock_count_id' => $count->id]);
                }
            }
            AuditLog::record('stock_counted', "stock_count:{$count->id}", "{$outlet->name} {$date->toDateString()}");

            return $count;
        });
    }

    private function closeTransfer(StockTransfer $transfer, Employee $employee, StockTransferStatus $status): void
    {
        DB::transaction(function () use ($transfer, $employee, $status) {
            $locked = StockTransfer::whereKey($transfer->id)->lockForUpdate()->with('items', 'fromOutlet', 'toOutlet')->firstOrFail();
            if (! $locked->isOpen()) {
                throw ValidationException::withMessages(['stock' => 'Transfer ini sudah '.strtolower($locked->status->label()).'.']);
            }
            if ($status === StockTransferStatus::Cancelled) {
                if ($locked->sent_by !== $employee->id) {
                    throw ValidationException::withMessages(['stock' => 'Hanya pengirim yang bisa membatalkan transfer.']);
                }
                $this->ensureKeeper($employee, $locked->fromOutlet);
            } else {
                // Penerima = penanggung jawab outlet tujuan, dan bukan orang yang mengirim (empat mata).
                $this->ensureKeeper($employee, $locked->toOutlet);
                if ($locked->sent_by === $employee->id) {
                    throw ValidationException::withMessages(['stock' => 'Pengirim tidak boleh mengonfirmasi penerimaan kirimannya sendiri.']);
                }
            }

            // Diterima → masuk ke outlet tujuan. Dibatalkan → kembali ke outlet asal (pembalik transfer keluar).
            [$outlet, $type, $label] = $status === StockTransferStatus::Received
                ? [$locked->toOutlet, StockMovementType::TransferIn, "Dari {$locked->fromOutlet->name}"]
                : [$locked->fromOutlet, StockMovementType::TransferOut, 'Transfer dibatalkan'];

            $shiftId = $this->shiftFor($outlet, $employee, today());
            $levels = $this->lockLevels($outlet, $locked->items->pluck('stock_item_id')->all());
            foreach ($locked->items as $line) {
                $this->move($levels[$line->stock_item_id], $type, $line->quantity, today(), $employee, [
                    'stock_transfer_id' => $locked->id, 'note' => $label, 'outlet_shift_id' => $shiftId,
                ]);
            }
            $locked->update(['status' => $status, 'closed_by' => $employee->id, 'closed_at' => now()]);
            AuditLog::record("stock_transfer_{$status->value}", "stock_transfer:{$locked->id}");
        });
    }

    /**
     * @param  array<string, mixed>  $extra
     */
    private function move(StockLevel $level, StockMovementType $type, float $quantity, CarbonInterface $date, Employee|User|null $actor, array $extra = []): void
    {
        StockMovement::create([
            'outlet_id' => $level->outlet_id,
            'stock_item_id' => $level->stock_item_id,
            'type' => $type,
            'quantity' => round($quantity, 2),
            'movement_date' => $date->toDateString(),
            'employee_id' => $actor instanceof Employee ? $actor->id : null,
            'user_id' => $actor instanceof User ? $actor->id : null,
        ] + $extra);

        $level->update(['quantity' => round($level->quantity + $quantity, 2)]);
    }

    /**
     * Kunci baris saldo (dibuat bila belum ada) agar dua input bersamaan tidak saling menimpa.
     *
     * @param  list<int>  $itemIds
     * @return array<int, StockLevel> stock_item_id => saldo
     */
    private function lockLevels(Outlet $outlet, array $itemIds): array
    {
        // insertOrIgnore: dua input pertama kali bersamaan tidak gagal karena baris saldo dibuat dua kali.
        $now = now();
        StockLevel::query()->insertOrIgnore(array_map(fn (int $itemId) => [
            'outlet_id' => $outlet->id, 'stock_item_id' => $itemId, 'created_at' => $now, 'updated_at' => $now,
        ], $itemIds));

        return StockLevel::query()->with('item:id,name,unit')
            ->where('outlet_id', $outlet->id)->whereIn('stock_item_id', $itemIds)
            ->lockForUpdate()->get()->keyBy('stock_item_id')->all();
    }

    /**
     * @param  array<int, StockLevel>  $levels
     * @param  array<int, float>  $quantities
     */
    private function ensureEnough(array $levels, array $quantities): void
    {
        $short = [];
        foreach ($quantities as $itemId => $qty) {
            $level = $levels[$itemId];
            if ($qty > $level->quantity) {
                $short[] = "{$level->item->name} (stok ".Quantity::format($level->quantity)." {$level->item->unit})";
            }
        }
        if ($short !== []) {
            throw ValidationException::withMessages([
                'items' => 'Stok tidak cukup: '.implode(', ', $short).'. Catat barang masuk dulu atau hubungi admin.',
            ]);
        }
    }

    /**
     * Buang baris kosong/0, tolak angka negatif atau bukan angka, dan pastikan barangnya aktif & milik lini outlet.
     *
     * @param  array<int|string, mixed>  $quantities
     * @return array<int, float>
     */
    private function cleanQuantities(array $quantities, Outlet $outlet): array
    {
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

        $active = StockItem::active()->forLine($outlet)->whereKey(array_keys($clean))->pluck('id')->all();
        if (count($active) !== count($clean)) {
            throw ValidationException::withMessages(['items' => 'Ada barang yang tidak dikenal atau sudah nonaktif.']);
        }

        return $clean;
    }

    /**
     * Admin selalu boleh; karyawan hanya untuk outlet yang menjadi tanggung jawab stoknya.
     */
    private function ensureKeeper(Employee|User $actor, Outlet $outlet): void
    {
        if ($actor instanceof Employee && ! $actor->isStockKeeperAt($outlet)) {
            throw ValidationException::withMessages(['stock' => "Kamu bukan penanggung jawab stok {$outlet->name}."]);
        }
    }

    /**
     * Shift saat pergerakan terjadi: jadwal karyawan di outlet itu pada tanggal tersebut
     * (yang jamnya mencakup sekarang bila ada), lalu shift outlet yang sedang berjalan.
     */
    public function shiftFor(Outlet $outlet, Employee|User $actor, CarbonInterface $date): ?int
    {
        $now = now();
        $shifts = $outlet->shifts()->get();
        $running = $shifts->first(function (OutletShift $shift) use ($now) {
            foreach ([$now->copy()->subDay(), $now] as $day) {
                [$start, $end] = $shift->windowOn($day);
                if ($now->between($start, $end)) {
                    return true;
                }
            }

            return false;
        });

        if ($actor instanceof Employee) {
            $scheduled = ScheduleSlot::query()->where('outlet_id', $outlet->id)
                ->where('employee_id', $actor->id)->where('date', $date->toDateString())
                ->pluck('outlet_shift_id');
            if ($scheduled->count() === 1) {
                return $scheduled->first();
            }
            if ($running && $scheduled->contains($running->id)) {
                return $running->id;
            }
            if ($scheduled->isNotEmpty()) {
                return $scheduled->first();
            }
        }

        return $date->isSameDay($now) ? $running?->id : null;
    }

    /**
     * Pemakaian dicatat sekali per outlet + tanggal + shift. Dicek sesudah saldo dikunci,
     * jadi dua kiriman bersamaan (double tap) tetap tertolak salah satunya.
     */
    private function ensureUsageNotRecorded(Outlet $outlet, CarbonInterface $date, ?int $shiftId): void
    {
        $exists = StockMovement::where('outlet_id', $outlet->id)
            ->where('type', StockMovementType::Usage)
            ->where('is_automatic', false)
            ->whereDate('movement_date', $date->toDateString())
            ->when($shiftId, fn ($query) => $query->where('outlet_shift_id', $shiftId), fn ($query) => $query->whereNull('outlet_shift_id'))
            ->exists();

        if ($exists) {
            throw ValidationException::withMessages(['items' => 'Pemakaian shift ini sudah diinput, batalkan dulu kalau mau mengubah.']);
        }
    }

    /**
     * @param  array<int, StockLevel>  $levels
     */
    private function ensureNotAutomatic(Outlet $outlet, array $levels): void
    {
        $auto = collect($levels)->filter(fn (StockLevel $l) => AutoUsage::covers($l->item, $outlet))->map(fn (StockLevel $l) => $l->item->name);
        if ($auto->isNotEmpty()) {
            throw ValidationException::withMessages(['items' => $auto->implode(', ').' dicatat otomatis dari penjualan POS, tidak perlu diinput.']);
        }
    }

    private function countedAfter(int $outletId, int $itemId, CarbonInterface $moment): bool
    {
        // opname hanya mengunci barang yang ikut dihitung (degan tidak ikut opname)
        return StockCount::where('outlet_id', $outletId)->where('created_at', '>=', $moment)
            ->whereHas('items', fn ($query) => $query->where('stock_item_id', $itemId))->exists()
            // hitung fisik harian (tanpa stock_count) juga mengunci catatan sebelumnya
            || StockMovement::where('outlet_id', $outletId)->where('type', StockMovementType::Count)
                ->whereNull('stock_count_id')->where('created_at', '>=', $moment)->exists();
    }
}
