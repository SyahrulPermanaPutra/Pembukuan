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
 * - items = porsi terjual per menu ("Nama item varian" => qty bersih refund), dasar pemakaian otomatis per shift.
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
     * @return array{transaksi: int, count: int, open: bool, payments: array<string, int>, items: array<string, float>} open = ada shift POS yang belum ditutup kasir
     *
     * @throws PosUnavailableException
     */
    public function forShift(Outlet $outlet, OutletShift $shift, string $date): array
    {
        $result = $this->shiftsOn($outlet, $date)[$shift->id] ?? null;
        if ($result === null) {
            $day = CarbonImmutable::parse($date)->translatedFormat('d M');
            throw new PosUnavailableException("Shift POS untuk {$shift->label} {$day} tidak ditemukan. Pastikan kasir sudah membuka shift di POS.");
        }

        return ['transaksi' => $result['transaksi'], 'count' => $result['count'], 'open' => $result['open'], 'payments' => $result['payments'], 'items' => $result['items']];
    }

    /**
     * Semua shift outlet (wajib rekap) pada satu tanggal yang punya shift POS, dengan satu panggilan POS.
     * start = jam kasir membuka shift POS paling awal, end = jam menutup paling akhir (null bila masih terbuka).
     * payments = net per metode bayar POS ("Cash", "QRIS", "GoFood", "GrabFood", "ShopeeFood", ...).
     * items = porsi terjual per menu ("item varian" => qty − refund).
     *
     * @return array<int, array{transaksi: int, count: int, open: bool, start: CarbonImmutable, end: ?CarbonImmutable, payments: array<string, int>, items: array<string, float>}> per outlet_shift_id
     *
     * @throws PosUnavailableException
     */
    public function shiftsOn(Outlet $outlet, string $date): array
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

        $results = [];
        foreach (collect($transactions)->groupBy(fn (array $t) => $t['shift']['shift_id'] ?? '') as $posShiftId => $rows) {
            $posStart = $this->parseTime($rows->first()['shift']['starting_date'] ?? null);
            if ($posShiftId === '' || $posStart === null) {
                continue;
            }
            $nearest = $candidates->sortBy(fn (array $c) => abs($c['start']->diffInMinutes($posStart)))->first();
            if ($nearest === null || abs($nearest['start']->diffInMinutes($posStart)) > $limit) {
                continue;
            }

            $posEnd = $this->parseTime($rows->first()['shift']['end_date'] ?? null);
            $r = $results[$nearest['id']] ?? ['transaksi' => 0, 'count' => 0, 'open' => false, 'start' => $posStart, 'end' => $posEnd, 'payments' => [], 'items' => []];
            $r['open'] = $r['open'] || $posEnd === null;
            $r['start'] = $posStart->lt($r['start']) ? $posStart : $r['start'];
            $r['end'] = $r['open'] ? null : ($r['end'] === null || $posEnd->gt($r['end']) ? $posEnd : $r['end']);
            foreach ($rows as $t) {
                $net = (int) $t['totalPrice'] - (int) ($t['totalRefund'] ?? 0);
                $r['transaksi'] += $net;
                $r['count']++;
                $method = is_string($t['payment'] ?? null) ? $t['payment'] : '';
                $r['payments'][$method] = ($r['payments'][$method] ?? 0) + $net;
                foreach ($t['items'] ?? [] as $line) {
                    $menu = trim(($line['item_name'] ?? '').' '.($line['variant_name'] ?? ''));
                    $qty = (float) ($line['quantity'] ?? 0) - array_sum(array_map(fn (array $r) => (float) ($r['quantity'] ?? 0), $line['refunds'] ?? []));
                    if ($menu !== '' && $qty > 0) {
                        $r['items'][$menu] = ($r['items'][$menu] ?? 0) + $qty;
                    }
                }
            }
            $results[$nearest['id']] = $r;
        }

        return $results;
    }

    /**
     * Untuk tampilan form rekap: sama dengan forShift, disimpan di cache 1 menit. Alasan gagal ikut disimpan,
     * agar membuka ulang halaman saat POS bermasalah tidak memanggil POS lagi tiap kali.
     *
     * @return array{transaksi: int, count: int, open: bool, payments: array<string, int>, items: array<string, float>}|string string = alasan gagal
     */
    public function preview(Outlet $outlet, OutletShift $shift, string $date): array|string
    {
        return Cache::remember("xenpos.preview.v2.{$outlet->id}.{$shift->id}.{$date}", 60, function () use ($outlet, $shift, $date) {
            try {
                return $this->forShift($outlet, $shift, $date);
            } catch (PosUnavailableException $e) {
                return $e->getMessage();
            }
        });
    }

    /**
     * Nominal GoFood/GrabFood/ShopeeFood rekap dari total per metode bayar POS.
     *
     * @param  array<string, int>  $payments
     * @return array<string, int> kolom rekap => nominal
     */
    public static function onlineAmounts(array $payments): array
    {
        return array_map(fn (string $method) => max(0, (int) ($payments[$method] ?? 0)), BookkeepingEntry::ONLINE_FIELDS);
    }

    /**
     * Isi ulang total transaksi & online food rekap dari POS (aksi admin).
     *
     * @throws PosUnavailableException
     */
    public function sync(BookkeepingEntry $entry): BookkeepingEntry
    {
        $sales = $this->forShift($entry->outlet, $entry->outletShift, $entry->entry_date->toDateString());
        $entry->update(['transaksi' => $sales['transaksi'], 'pos_synced_at' => now(), 'pos_transaction_count' => $sales['count']]
            + self::onlineAmounts($sales['payments']));

        return $entry;
    }

    private function parseTime(?string $value): ?CarbonImmutable
    {
        return $value ? CarbonImmutable::parse($value)->setTimezone(config('app.timezone')) : null;
    }
}
