<?php

namespace App\Services\Kasir;

use App\Exceptions\PosUnavailableException;
use App\Models\BookkeepingEntry;
use App\Models\Outlet;
use App\Models\OutletShift;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Cache;

/**
 * Total transaksi satu shift outlet menurut POS XenPOS.
 *
 * - Kasir membuka & menutup "shift POS" sendiri (biasanya 1 per shift kita). Tiap shift POS
 *   dicocokkan ke shift outlet (yang wajib rekap) dengan jam mulai paling dekat, maksimal
 *   `services.xenpos.shift_match_minutes`. Bila kasir membuka lebih dari satu shift POS untuk
 *   satu shift kita, semuanya dijumlahkan.
 * - Total = Σ (totalPrice − totalRefund) per transaksi = "Net Sales" di backoffice.
 * - Gagal (POS mati, outlet belum dipetakan, shift POS tidak ada) → PosUnavailableException.
 */
class PosSales
{
    public function __construct(private XenPosClient $client) {}

    public static function isEnabledFor(Outlet $outlet): bool
    {
        return XenPosClient::isConfigured() && $outlet->pos_outlet_id !== null;
    }

    /**
     * @return array{transaksi: int, count: int, open: bool} open = ada shift POS yang belum ditutup kasir
     *
     * @throws PosUnavailableException
     */
    public function forShift(Outlet $outlet, OutletShift $shift, string $date): array
    {
        if (! self::isEnabledFor($outlet)) {
            throw new PosUnavailableException("{$outlet->name} belum terhubung ke POS.");
        }

        $day = CarbonImmutable::parse($date);
        // Rentang +1 hari agar shift yang lewat tengah malam ikut terambil.
        $transactions = $this->client->transactions($outlet->pos_outlet_id, $date, $day->addDay()->toDateString());
        $candidates = $outlet->shifts()->where('requires_recap', true)->get()
            ->map(fn (OutletShift $s) => ['id' => $s->id, 'start' => $s->windowOn($day)[0]]);
        $limit = (int) config('services.xenpos.shift_match_minutes');

        $result = ['transaksi' => 0, 'count' => 0, 'open' => false];
        $matched = false;
        foreach (collect($transactions)->groupBy(fn (array $t) => $t['shift']['shift_id'] ?? '') as $posShiftId => $rows) {
            $posStart = $this->parseTime($rows->first()['shift']['starting_date'] ?? null);
            if ($posShiftId === '' || $posStart === null) {
                continue;
            }
            $nearest = $candidates->sortBy(fn (array $c) => abs($c['start']->diffInMinutes($posStart)))->first();
            if ($nearest === null || $nearest['id'] !== $shift->id || abs($nearest['start']->diffInMinutes($posStart)) > $limit) {
                continue;
            }

            $matched = true;
            $result['open'] = $result['open'] || ($rows->first()['shift']['end_date'] ?? null) === null;
            foreach ($rows as $t) {
                $result['transaksi'] += (int) $t['totalPrice'] - (int) ($t['totalRefund'] ?? 0);
                $result['count']++;
            }
        }

        if (! $matched) {
            throw new PosUnavailableException("Shift POS untuk {$shift->label} {$day->translatedFormat('d M')} tidak ditemukan. Pastikan kasir sudah membuka shift di POS.");
        }

        return $result;
    }

    /**
     * Untuk tampilan form rekap: sama dengan forShift, disimpan di cache 1 menit.
     *
     * @return array{transaksi: int, count: int, open: bool}|string string = alasan gagal
     */
    public function preview(Outlet $outlet, OutletShift $shift, string $date): array|string
    {
        try {
            return Cache::remember("xenpos.preview.{$outlet->id}.{$shift->id}.{$date}", 60, fn () => $this->forShift($outlet, $shift, $date));
        } catch (PosUnavailableException $e) {
            return $e->getMessage();
        }
    }

    /**
     * Isi ulang total transaksi rekap dari POS (aksi admin).
     *
     * @throws PosUnavailableException
     */
    public function sync(BookkeepingEntry $entry): BookkeepingEntry
    {
        $sales = $this->forShift($entry->outlet, $entry->outletShift, $entry->entry_date->toDateString());
        $entry->update(['transaksi' => $sales['transaksi'], 'pos_synced_at' => now(), 'pos_transaction_count' => $sales['count']]);

        return $entry;
    }

    private function parseTime(?string $value): ?CarbonImmutable
    {
        return $value ? CarbonImmutable::parse($value)->setTimezone(config('app.timezone')) : null;
    }
}
