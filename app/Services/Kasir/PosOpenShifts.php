<?php

namespace App\Services\Kasir;

use App\Exceptions\PosUnavailableException;
use App\Models\AuditLog;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;

/**
 * Shift POS XenPOS yang tertinggal terbuka (tidak bisa di-End Shift dari aplikasi kasir, biasanya karena
 * shift baru sudah dibuka sebelum shift lama ditutup, atau ada shift dobel otomatis jam pergantian).
 *
 * Aturan: shift terbuka paling baru di outlet = shift AKTIF, tidak ditawarkan untuk ditutup kecuali owner
 * mencentang "izinkan". close() selalu memeriksa ulang ke POS (masih terbuka? bukan shift terbaru?)
 * lalu memanggil endpoint yang sama dengan tombol End Shift aplikasi kasir; jam selesai = waktu sekarang.
 * Setiap penutupan dicatat ke audit_logs (`pos_shift_closed`).
 */
class PosOpenShifts
{
    public const LOOKBACK_DAYS = 90;

    private const PAGE_SIZE = 100;

    private const MAX_PAGES = 10;

    private const COUNTS_KEY = 'xenpos.open_shift_counts';

    private const COUNTS_ERROR_KEY = 'xenpos.open_shift_counts.error';

    public function __construct(private XenPosClient $client) {}

    public static function isEnabled(): bool
    {
        return XenPosClient::isConfigured();
    }

    /**
     * Outlet POS yang bisa dilihat akun XenPOS: [pos_outlet_id => "Bisnis — Outlet"].
     *
     * @return array<int, string>
     *
     * @throws PosUnavailableException
     */
    public function outlets(): array
    {
        return Cache::remember('xenpos.outlets', now()->addMinutes(30), function () {
            $list = [];
            foreach ($this->client->businesses() as $business) {
                foreach ($business['outlets'] ?? [] as $outlet) {
                    $name = trim((string) $outlet['outlet_name']);
                    $list[(int) $outlet['outlet_id']] = $name === trim((string) $business['business_name'])
                        ? $name : "{$business['business_name']} — {$name}";
                }
            }

            return $list;
        });
    }

    /**
     * Shift yang belum ditutup di satu outlet POS, terbaru dulu.
     *
     * @return list<array{id: string, start: Carbon, cashiers: list<string>, transactions: int, last_transaction: ?Carbon,
     *     expected: int, active: bool, empty: bool, next_start: ?Carbon, auto_duplicate: bool}>
     *
     * @throws PosUnavailableException
     */
    public function forOutlet(int $posOutletId, int $days = self::LOOKBACK_DAYS): array
    {
        $shifts = $this->history($posOutletId, $days);
        $rows = [];
        foreach ($shifts as $i => $shift) {
            if (filled($shift['end_date'] ?? null)) {
                continue;
            }
            $cashiers = collect($shift['shiftCashiers'] ?? [])->pluck('cashier_name')
                ->whenEmpty(fn () => collect($shift['cashiers'] ?? [])->pluck('name'))
                ->map(fn ($n) => trim((string) $n))->filter()->values()->all();
            $transactions = $shift['transactions'] ?? [];
            $last = collect($transactions)->pluck('createdAt')->filter()->max();
            $next = $shifts[$i - 1] ?? null; // daftar terbaru dulu → shift sesudahnya ada di indeks sebelumnya

            $rows[] = [
                'id' => (string) $shift['shift_id'],
                'start' => $this->time($shift['starting_date']),
                'cashiers' => $cashiers,
                'transactions' => count($transactions),
                'last_transaction' => $last ? $this->time($last) : null,
                'expected' => (int) ($shift['total_expected'] ?? 0),
                'active' => $i === 0,
                'empty' => $transactions === [],
                'next_start' => $next ? $this->time($next['starting_date']) : null,
                // Pola yang sering muncul: shift berisi semua kasir, dibuka tepat di pergantian jam, tanpa transaksi.
                'auto_duplicate' => $transactions === [] && count($cashiers) >= 6,
            ];
        }

        return $rows;
    }

    /**
     * forOutlet() dengan cache 5 menit: riwayat 90 hari butuh beberapa panggilan POS (±3 detik per halaman).
     *
     * @return list<array<string, mixed>>
     *
     * @throws PosUnavailableException
     */
    public function cachedForOutlet(int $posOutletId, bool $fresh = false): array
    {
        $key = self::outletCacheKey($posOutletId);
        if ($fresh) {
            Cache::forget($key);
        }

        // Cache tidak boleh berisi objek (cache.serializable_classes = false): tanggal disimpan sebagai string ISO.
        $dates = ['start', 'last_transaction', 'next_start'];
        $rows = Cache::remember($key, now()->addMinutes(5), fn () => array_map(function (array $r) use ($dates) {
            foreach ($dates as $d) {
                $r[$d] = $r[$d]?->toIso8601String();
            }

            return $r;
        }, $this->forOutlet($posOutletId)));

        return array_map(function (array $r) use ($dates) {
            foreach ($dates as $d) {
                $r[$d] = $this->time($r[$d]);
            }

            return $r;
        }, $rows);
    }

    /**
     * Jumlah shift tertinggal (tidak termasuk shift aktif) per outlet POS, untuk dashboard.
     *
     * Mengecek semua outlet ke POS makan 15-45 detik, jadi dashboard tidak boleh menunggunya: angka segar 15 menit;
     * sesudahnya (sampai 1 hari) angka lama langsung tampil dan pengecekan ulang ke POS berjalan sesudah respons
     * terkirim (Cache::flexible). POS gagal dihubungi: galatnya diingat 5 menit agar tiap buka dashboard tidak
     * menunggu timeout lagi (angka lama tetap tampil bila ada). $fresh (tombol Cek ulang) = cek langsung ke POS.
     *
     * @return array<int, int> pos_outlet_id => jumlah (hanya yang > 0)
     *
     * @throws PosUnavailableException
     */
    public function counts(bool $fresh = false): array
    {
        if ($fresh) {
            Cache::forget(self::COUNTS_KEY);
            Cache::forget(self::COUNTS_ERROR_KEY);
        } elseif (is_string($error = Cache::get(self::COUNTS_ERROR_KEY))) {
            return Cache::get(self::COUNTS_KEY) ?? throw new PosUnavailableException($error);
        }

        // Kunci pengecekan latar 5 menit: proses yang mati di tengah jalan tidak mengunci pembaruan selamanya.
        return Cache::flexible(self::COUNTS_KEY, [now()->addMinutes(15), now()->addDay()], function () {
            try {
                $counts = [];
                foreach (array_keys($this->outlets()) as $outletId) {
                    $n = collect($this->forOutlet($outletId, 31))->where('active', false)->count();
                    if ($n > 0) {
                        $counts[$outletId] = $n;
                    }
                }

                return $counts;
            } catch (PosUnavailableException $e) {
                Cache::put(self::COUNTS_ERROR_KEY, $e->getMessage(), now()->addMinutes(5));

                throw $e;
            }
        }, ['seconds' => 300]);
    }

    /**
     * Tutup satu shift POS setelah dicek ulang ke POS.
     *
     * @throws PosUnavailableException pesan aman ditampilkan
     */
    public function close(int $posOutletId, string $shiftId, int $actualEndingCash, bool $allowActive = false): void
    {
        if ($actualEndingCash < 0) {
            throw new PosUnavailableException('Uang akhir tidak boleh minus.');
        }
        $detail = $this->client->shift($shiftId);
        if ((int) ($detail['outlet']['outlet_id'] ?? 0) !== $posOutletId) {
            throw new PosUnavailableException('Shift ini bukan milik outlet yang dipilih.');
        }
        if (filled($detail['end_date'] ?? null)) {
            throw new PosUnavailableException('Shift ini sudah ditutup.');
        }
        $latest = $this->client->shiftHistory($posOutletId, 1, 1)[0]['shift_id'] ?? null;
        if (! $allowActive && $latest === $shiftId) {
            throw new PosUnavailableException('Ini shift aktif (terbaru) di outlet. Tutup dari aplikasi kasir.');
        }

        $this->client->endShift($shiftId, $actualEndingCash);

        $start = $this->time($detail['starting_date'] ?? null)?->format('d M Y H:i');
        AuditLog::record('pos_shift_closed', "pos_shift:{$shiftId}",
            "Tutup shift POS outlet {$posOutletId} mulai {$start}, uang akhir Rp".number_format($actualEndingCash, 0, ',', '.'));
        // Kurangi angka dashboard di tempat (bukan dihapus): menghapus memaksa dashboard berikutnya menunggu cek penuh ke POS.
        if (is_array($counts = Cache::get(self::COUNTS_KEY)) && isset($counts[$posOutletId])) {
            $counts[$posOutletId]--;
            Cache::put(self::COUNTS_KEY, array_filter($counts), now()->addDay());
        }
        $key = self::outletCacheKey($posOutletId);
        if (is_array($rows = Cache::get($key))) {
            Cache::put($key, array_values(array_filter($rows, fn (array $r) => $r['id'] !== $shiftId)), now()->addMinutes(5));
        }
    }

    private static function outletCacheKey(int $posOutletId): string
    {
        return "xenpos.open_shifts.{$posOutletId}";
    }

    /**
     * @return list<array<string, mixed>> terbaru dulu, hanya `$days` hari terakhir
     *
     * @throws PosUnavailableException
     */
    private function history(int $posOutletId, int $days): array
    {
        $since = now()->subDays($days);
        $all = [];
        for ($page = 1; $page <= self::MAX_PAGES; $page++) {
            $batch = $this->client->shiftHistory($posOutletId, $page, self::PAGE_SIZE);
            $older = false;
            foreach ($batch as $shift) {
                if ($this->time($shift['starting_date'] ?? null)?->lt($since) ?? true) {
                    $older = true;

                    continue;
                }
                $all[$shift['shift_id']] = $shift;
            }
            if ($older || count($batch) < self::PAGE_SIZE) {
                break;
            }
        }

        return collect($all)->sortByDesc(fn (array $s) => $s['starting_date'])->values()->all();
    }

    private function time(?string $iso): ?Carbon
    {
        return $iso ? Carbon::parse($iso)->timezone(config('app.timezone')) : null;
    }
}
