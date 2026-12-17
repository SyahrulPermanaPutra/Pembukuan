<?php

namespace App\Console\Commands;

use App\Enums\StockMovementType;
use App\Models\AuditLog;
use App\Models\BusinessLine;
use App\Models\Outlet;
use App\Models\StationCount;
use App\Models\StockEdit;
use App\Models\StockLevel;
use App\Models\StockLoss;
use App\Models\StockMovement;
use App\Models\StockRequest;
use App\Services\Stok\Quantity;
use Illuminate\Console\Command;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * Bersihkan sekali pakai data stok uji coba Toko Kopi Tiada Tara (permintaan owner 17 Des 2026).
 *
 * Dipertahankan: master Barang dan semua data impor spreadsheet riwayat Desember (catatan
 * "Impor spreadsheet" + opname SO). Dihapus: pergerakan stok lainnya (saldo gudang dikembalikan), Edit Stok,
 * Permintaan Barang, Rusak & Terbuang (+ foto), Hitung Sisa stasiun. Tanpa --apply hanya pratinjau.
 */
class PurgeTiadaTaraTrialStock extends Command
{
    protected $signature = 'stok:hapus-uji-coba-tiada-tara {--apply : Simpan perubahan (tanpa ini hanya pratinjau)}';

    protected $description = 'Hapus data stok uji coba Tiada Tara, kecuali impor spreadsheet';

    private const IMPORT_NOTE = 'Impor spreadsheet';

    public function handle(): int
    {
        $line = BusinessLine::where('code', 'cafe')->first();
        if ($line === null) {
            $this->error('Lini Tiada Tara (code cafe) tidak ditemukan.');

            return self::FAILURE;
        }
        $apply = (bool) $this->option('apply');
        $outletIds = Outlet::query()->forLine($line)->pluck('id');
        $this->info(($apply ? 'MENYIMPAN' : 'PRATINJAU (tambahkan --apply untuk menyimpan)')." · {$line->name}");

        $photos = [];
        DB::beginTransaction();
        try {
            $this->purgeMovements($outletIds->all());

            $edits = StockEdit::with('item:id,name')->whereIn('outlet_id', $outletIds)->get();
            $this->section('Edit Stok', $edits->map(fn (StockEdit $e) => "{$e->created_at->format('d M H:i')} · {$e->item->name} "
                .Quantity::format($e->quantity_before).' → '.Quantity::format($e->quantity_after)));
            StockEdit::whereKey($edits->modelKeys())->delete();

            $requests = StockRequest::with(['items.item:id,name', 'employee:id,name'])->whereIn('outlet_id', $outletIds)->get();
            $this->section('Permintaan Barang', $requests->map(fn (StockRequest $r) => "{$r->created_at->format('d M H:i')} · {$r->employee->name} · {$r->status->label()} · "
                .$r->items->map(fn ($i) => $i->item->name.' '.Quantity::format($i->quantity_requested))->implode(', ')));
            StockRequest::whereKey($requests->modelKeys())->delete(); // item permintaan ikut terhapus (cascade)

            $losses = StockLoss::with(['item:id,name', 'employee:id,name'])->whereIn('outlet_id', $outletIds)->get();
            $this->section('Rusak & Terbuang', $losses->map(fn (StockLoss $l) => "{$l->created_at->format('d M H:i')} · {$l->employee->name} · {$l->type->label()} "
                ."{$l->item->name} ".Quantity::format($l->quantity)));
            $photos = $losses->pluck('photo_path')->filter()->all();
            StockLoss::whereKey($losses->modelKeys())->delete();

            $counts = StationCount::with('station:id,name')->whereIn('outlet_id', $outletIds)->get();
            $this->section('Hitung Sisa stasiun', $counts->map(fn (StationCount $c) => "{$c->count_date->format('d M')} · {$c->station->name}"));
            StationCount::whereKey($counts->modelKeys())->delete(); // item hitungan ikut terhapus (cascade)

            if (! $apply) {
                DB::rollBack();

                return self::SUCCESS;
            }
            AuditLog::record('stock_trial_purged', "business_line:{$line->id}",
                "edit {$edits->count()}, permintaan {$requests->count()}, rusak {$losses->count()}, hitung sisa {$counts->count()}");
            DB::commit();
        } catch (\RuntimeException $e) {
            DB::rollBack();
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        Storage::disk(config('absensi.photo_disk'))->delete($photos);
        $this->info('Selesai.');

        return self::SUCCESS;
    }

    /**
     * Pergerakan stok selain impor spreadsheet (opname = SO impor, tetap): hapus dan kembalikan saldo gudang.
     *
     * @param  list<int>  $outletIds
     */
    private function purgeMovements(array $outletIds): void
    {
        $movements = StockMovement::with('item:id,name,unit')->whereIn('outlet_id', $outletIds)
            ->where('type', '!=', StockMovementType::Count)
            // Saldo awal impor bercatatan "Saldo awal 1 Des (Impor spreadsheet)", jadi dicocokkan sebagian.
            ->where(fn ($q) => $q->whereNull('note')->orWhere('note', 'not like', '%'.self::IMPORT_NOTE.'%'))
            ->orderBy('id')->get();

        $lines = [];
        foreach ($movements as $m) {
            $level = StockLevel::where('outlet_id', $m->outlet_id)->where('stock_item_id', $m->stock_item_id)->lockForUpdate()->sole();
            $after = round($level->quantity - $m->quantity, 2);
            if ($after < 0) {
                throw new \RuntimeException("Stok {$m->item->name} jadi minus ({$after}) bila catatan #{$m->id} dihapus. Dibatalkan.");
            }
            $lines[] = "{$m->created_at->format('d M H:i')} · {$m->type->label()} {$m->item->name} ".Quantity::signed($m->quantity)
                ." {$m->item->unit} · stok ".Quantity::format($level->quantity).' → '.Quantity::format($after);
            $level->update(['quantity' => $after]);
            $m->delete();
        }
        $this->section('Riwayat Stok (bukan impor spreadsheet)', collect($lines));
    }

    private function section(string $title, Collection $lines): void
    {
        $this->newLine();
        $this->line("== {$title}: {$lines->count()} ==");
        $lines->each(fn (string $l) => $this->line("  - {$l}"));
    }
}
