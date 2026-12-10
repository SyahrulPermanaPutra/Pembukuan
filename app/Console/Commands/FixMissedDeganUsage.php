<?php

namespace App\Console\Commands;

use App\Enums\StockMovementType;
use App\Models\AuditLog;
use App\Models\BookkeepingEntry;
use App\Models\Outlet;
use App\Models\StockCount;
use App\Models\StockItem;
use App\Models\StockLevel;
use App\Models\StockMovement;
use App\Services\Stok\Quantity;
use Carbon\CarbonInterface;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Koreksi sekali pakai: Terpakai Degan Utuh shift pagi yang tidak terkirim di rekap (bug sebelum d6170cad).
 *
 * Per outlet: catat pemakaian shift pagi (jenis Pemakaian, terikat shift pagi) dan, bila diberi stok awal,
 * penyesuaian agar stok sebelum shift pagi = angka itu. Pergerakan sesudah rekap pagi diputar ulang:
 * hitung fisik harian sesudahnya tetap pada angka fisiknya (selisihnya dihitung ulang), lainnya ikut bergeser.
 * Ringkasan stok rekap pagi (stock_summary) ikut diperbarui. Tanpa --apply hanya pratinjau.
 */
class FixMissedDeganUsage extends Command
{
    protected $signature = 'stok:koreksi-degan-pagi
        {--date=2026-12-10 : Tanggal kerja shift pagi}
        {--apply : Simpan perubahan (tanpa ini hanya pratinjau)}';

    protected $description = 'Koreksi sekali pakai Terpakai Degan Utuh shift pagi yang tidak terkirim';

    /** outlet (bagian nama) => [stok awal shift pagi atau null, terpakai] */
    private const FIXES = [
        'Ketintang' => [400, 48],
        'Ngagel' => [256, 62],
        'Merr' => [null, 62],
        'Keputih' => [null, 121],
    ];

    public function handle(): int
    {
        $date = $this->option('date');
        $apply = (bool) $this->option('apply');
        $this->info(($apply ? 'MENYIMPAN' : 'PRATINJAU (tambahkan --apply untuk menyimpan)')." · tanggal {$date}");

        $failed = false;
        foreach (self::FIXES as $name => [$opening, $used]) {
            $this->newLine();
            $this->line("== {$name} ==");
            DB::beginTransaction();
            try {
                $this->fixOutlet($name, $opening, $used, $date);
                $apply ? DB::commit() : DB::rollBack(); // pratinjau: semua perubahan dibatalkan
            } catch (\RuntimeException $e) {
                DB::rollBack();
                $this->error($e->getMessage());
                $failed = true;
            }
        }

        return $failed ? self::FAILURE : self::SUCCESS;
    }

    private function fixOutlet(string $name, ?float $opening, float $used, string $date): void
    {
        $outlets = Outlet::where('name', 'like', "%{$name}%")->get();
        if ($outlets->count() !== 1) {
            throw new \RuntimeException("Outlet '{$name}' ditemukan {$outlets->count()}, harus tepat 1. Dilewati.");
        }
        $outlet = $outlets->first();

        $items = StockItem::forLine($outlet)->where('recap_usage_required', true)->where('name', 'like', 'degan%')->get();
        if ($items->count() !== 1) {
            throw new \RuntimeException("Barang Degan Utuh (recap_usage_required) ditemukan {$items->count()}, harus tepat 1. Dilewati.");
        }
        $item = $items->first();

        $shift = $outlet->shifts()->where('name', 'pagi')->first()
            ?? throw new \RuntimeException('Outlet tidak punya shift pagi. Dilewati.');
        $entry = BookkeepingEntry::where('outlet_id', $outlet->id)->where('outlet_shift_id', $shift->id)
            ->whereDate('entry_date', $date)->first()
            ?? throw new \RuntimeException('Rekap shift pagi tanggal ini belum ada. Dilewati.');

        $itemMoves = fn () => StockMovement::where('outlet_id', $outlet->id)->where('stock_item_id', $item->id);
        if ($itemMoves()->where('outlet_shift_id', $shift->id)->whereDate('movement_date', $date)
            ->whereIn('type', [StockMovementType::Usage, StockMovementType::Count])->exists()) {
            throw new \RuntimeException("Shift pagi sudah punya catatan Pemakaian/Hitung fisik {$item->name} (sudah dikoreksi?). Dilewati.");
        }
        if (StockCount::where('outlet_id', $outlet->id)->where('created_at', '>', $entry->created_at)->exists()) {
            throw new \RuntimeException('Sudah ada stok opname sesudah rekap pagi; koreksi manual lewat panel. Dilewati.');
        }

        $level = StockLevel::where('outlet_id', $outlet->id)->where('stock_item_id', $item->id)->lockForUpdate()->firstOrFail();
        $later = $itemMoves()->where('created_at', '>', $entry->created_at)->orderBy('created_at')->orderBy('id')->get();
        $afterPagiOld = round($level->quantity - $later->sum('quantity'), 2);

        // Stok sebelum shift pagi menurut sistem = sisa sesudah rekap pagi (pagi tidak punya catatan degan).
        $at = $entry->created_at;
        $running = $afterPagiOld;
        if ($opening !== null && round($opening - $running, 2) != 0) {
            $this->line('Stok sebelum pagi: sistem '.Quantity::format($running).' → '.Quantity::format($opening));
            $this->insert($outlet->id, $item->id, StockMovementType::Adjustment, $opening - $running, $date, null,
                "Koreksi: stok awal shift pagi {$item->name} seharusnya ".Quantity::format($opening), $at);
            $running = $opening;
        }
        $this->insert($outlet->id, $item->id, StockMovementType::Usage, -$used, $date, $shift->id,
            'Koreksi: terpakai shift pagi tidak terkirim di rekap', $at);
        $running = round($running - $used, 2);
        $afterPagiNew = $running;
        $this->line("Terpakai pagi {$used} → sisa sesudah pagi ".Quantity::format($afterPagiNew).' (sebelumnya '.Quantity::format($afterPagiOld).')');

        // Putar ulang pergerakan sesudah rekap pagi.
        $old = $afterPagiOld;
        foreach ($later as $move) {
            $before = $running;
            $oldQty = $move->quantity;
            if ($move->type === StockMovementType::Count) {
                $physical = round($old + $move->quantity, 2);
                $diff = round($physical - $running, 2);
                $move->update([
                    'quantity' => $diff,
                    'note' => preg_replace('/sistem [-\d.,]+ →/u', 'sistem '.Quantity::format($running).' →', (string) $move->note),
                ]);
                $running = $physical;
            } else {
                $running = round($running + $move->quantity, 2);
            }
            $old = round($old + $oldQty, 2);
            $this->line(sprintf('  #%d %s %s %s: %s → %s', $move->id, $move->movement_date->toDateString(), $move->type->value,
                Quantity::signed($move->quantity), Quantity::format($before), Quantity::format($running)));
        }

        $this->line('Stok sekarang: '.Quantity::format($level->quantity).' → '.Quantity::format($running));
        $level->update(['quantity' => $running]);

        $summary = $entry->stock_summary ?? [];
        $summary[$item->name] = array_merge($summary[$item->name] ?? ['unit' => $item->unit], ['terpakai' => $used, 'sisa' => $afterPagiNew]);
        $entry->update(['stock_summary' => $summary]);

        AuditLog::record('stock_degan_fix', "outlet:{$outlet->id}", "{$item->name} {$date} pagi · terpakai {$used}"
            .($opening !== null ? ' · stok awal '.Quantity::format($opening) : '').' · stok '.Quantity::format($running));
    }

    private function insert(int $outletId, int $itemId, StockMovementType $type, float $qty, string $date, ?int $shiftId, string $note, CarbonInterface $at): void
    {
        $move = new StockMovement([
            'outlet_id' => $outletId, 'stock_item_id' => $itemId, 'type' => $type, 'quantity' => round($qty, 2),
            'movement_date' => $date, 'outlet_shift_id' => $shiftId, 'note' => $note,
        ]);
        $move->created_at = $move->updated_at = $at;
        $move->save();
    }
}
