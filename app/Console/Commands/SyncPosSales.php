<?php

namespace App\Console\Commands;

use App\Exceptions\PosUnavailableException;
use App\Models\Outlet;
use App\Services\Kasir\XenPosClient;
use App\Services\Stok\AutoUsage;
use App\Services\Stok\PosItemSalesSync;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;

/**
 * Salin penjualan per menu dari POS untuk semua outlet yang terhubung.
 * Default: 7 hari terakhir sampai kemarin (refund yang menyusul ikut terbarui).
 * Setelah itu pemakaian otomatis (Cup, Cup Teh, Yakult, Madu, Degan Ijo) dicatat untuk tanggal yang belum tercatat.
 * Ambil riwayat 1 tahun sekali di awal: --from=<tanggal setahun lalu>.
 * Di hosting cPanel jalankan langsung dari Cron Jobs, sekali sehari:
 *   php ~/ops/artisan stok:sync-pos-sales
 */
class SyncPosSales extends Command
{
    /** Rentang per permintaan ke POS, supaya respons tidak terlalu besar. */
    private const CHUNK_DAYS = 7;

    protected $signature = 'stok:sync-pos-sales
        {--from= : Tanggal awal (Y-m-d), default 6 hari sebelum --to}
        {--to= : Tanggal akhir (Y-m-d), default kemarin}
        {--outlet=* : Kode outlet (default semua yang terhubung ke POS)}';

    protected $description = 'Salin penjualan per menu dari POS XenPOS (dasar resep & prediksi stok)';

    public function handle(PosItemSalesSync $sync, AutoUsage $autoUsage): int
    {
        if (! XenPosClient::isConfigured()) {
            $this->error('Akun POS belum diatur (XENPOS_EMAIL / XENPOS_PASSWORD).');

            return self::FAILURE;
        }

        $to = CarbonImmutable::parse($this->option('to') ?? 'yesterday')->startOfDay();
        $from = CarbonImmutable::parse($this->option('from') ?? $to->subDays(6))->startOfDay();
        if ($from->gt($to)) {
            $this->error('--from tidak boleh setelah --to.');

            return self::FAILURE;
        }

        $outlets = Outlet::query()->whereNotNull('pos_outlet_id')
            ->when($this->option('outlet'), fn ($q, $codes) => $q->whereIn('code', $codes))
            ->ordered()->get();
        if ($outlets->isEmpty()) {
            $this->warn('Tidak ada outlet yang terhubung ke POS.');

            return self::SUCCESS;
        }

        $failed = false;
        foreach ($outlets as $outlet) {
            for ($start = $from; $start->lte($to); $start = $start->addDays(self::CHUNK_DAYS)) {
                $end = $start->addDays(self::CHUNK_DAYS - 1)->min($to);
                try {
                    $result = $sync->sync($outlet, $start, $end);
                    $auto = $autoUsage->recordRange($outlet, $start, $end);
                    $this->line("{$outlet->name} {$start->toDateString()} s/d {$end->toDateString()}: {$result['items']} baris menu, {$result['modifiers']} baris modifier, {$auto} pemakaian otomatis.");
                } catch (PosUnavailableException $e) {
                    $failed = true;
                    $this->error("{$outlet->name} {$start->toDateString()} s/d {$end->toDateString()}: {$e->getMessage()}");
                }
            }
        }

        return $failed ? self::FAILURE : self::SUCCESS;
    }
}
