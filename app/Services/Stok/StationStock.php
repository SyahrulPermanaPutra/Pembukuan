<?php

namespace App\Services\Stok;

use App\Models\AuditLog;
use App\Models\Employee;
use App\Models\ScheduleSlot;
use App\Models\Station;
use App\Models\StationCount;
use App\Models\StockItem;
use App\Models\StockLoss;
use App\Models\StockRequestItem;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Saldo & hitung sisa barang stasiun (lini berstasiun; pilihan owner: opsi B).
 *  - Hitung sisa sekali per stasiun per hari kerja (biasanya shift CL saat tutup; hari kerja = tanggal mulai shift,
 *    jadi CL yang lewat tengah malam tetap tercatat di tanggal mulainya). Semua barang stasiun wajib diisi (0 boleh).
 *  - Periode = sejak hitungan sebelumnya (hari yang terlewat ikut ke hitungan berikutnya). Hitungan pertama: sisa awal 0.
 *  - Pemakaian = sisa awal + diterima dari gudang - spoiled - wasted - sisa fisik; disimpan sebagai snapshot.
 *  - Saldo berjalan (perkiraan) = sisa terakhir + diterima - spoiled - wasted sejak hitungan itu; dipakai untuk
 *    peringatan laporan rusak/terbuang yang melebihi saldo.
 */
class StationStock
{
    /** Hitung sisa masih dianggap milik shift ini sampai sekian jam setelah shift selesai. */
    private const GRACE_HOURS = 6;

    public function __construct(private readonly StationSupply $supply) {}

    /**
     * Hari kerja hitungan: tanggal mulai shift karyawan yang sedang/baru selesai berjalan (CL lewat tengah malam), selain itu hari ini.
     */
    public function workDate(Employee $employee, ?CarbonInterface $now = null): CarbonImmutable
    {
        $now = CarbonImmutable::instance($now ?? now());
        $slot = ScheduleSlot::query()->with('outletShift')->where('employee_id', $employee->id)
            ->whereIn('date', [$now->subDay()->toDateString(), $now->toDateString()])
            ->orderByDesc('date')->get()
            ->first(function (ScheduleSlot $slot) use ($now) {
                [$start, $end] = $slot->outletShift->windowOn($slot->date);

                return $now->gte($start) && $now->lte($end->addHours(self::GRACE_HOURS));
            });

        return $slot ? CarbonImmutable::parse($slot->date->toDateString()) : $now->startOfDay();
    }

    public function countOn(Station $station, CarbonInterface $date): ?StationCount
    {
        return StationCount::with(['employee:id,code,name', 'items.item:id,name,unit'])
            ->where('station_id', $station->id)->where('count_date', $date->toDateString())->first();
    }

    /**
     * Rincian per barang sejak hitungan terakhir stasiun ini (sebelum $until).
     *
     * @param  list<int>  $itemIds
     * @return array<int, array{opening: float, received: float, spoiled: float, wasted: float}>
     */
    public function movementsSinceLastCount(Station $station, array $itemIds, ?CarbonInterface $until = null): array
    {
        $until ??= now();
        $last = StationCount::query()->where('station_id', $station->id)->where('created_at', '<=', $until)->latest('created_at')->latest('id')->first();
        $since = $last?->created_at;
        $opening = $last ? $last->items()->pluck('closing', 'stock_item_id')->all() : [];

        $received = StockRequestItem::query()
            ->join('stock_requests', 'stock_requests.id', '=', 'stock_request_items.stock_request_id')
            ->where('stock_requests.station_id', $station->id)
            ->whereNotNull('stock_requests.handed_at')
            ->when($since, fn ($q) => $q->where('stock_requests.handed_at', '>', $since))
            ->where('stock_requests.handed_at', '<=', $until)
            ->whereIn('stock_request_items.stock_item_id', $itemIds)
            ->groupBy('stock_request_items.stock_item_id')
            ->selectRaw('stock_request_items.stock_item_id, SUM(COALESCE(stock_request_items.quantity_given, 0)) as total')
            ->pluck('total', 'stock_item_id')->all();

        $losses = StockLoss::query()->where('station_id', $station->id)
            ->when($since, fn ($q) => $q->where('created_at', '>', $since))
            ->where('created_at', '<=', $until)
            ->whereIn('stock_item_id', $itemIds)
            ->groupBy('stock_item_id', 'type')
            ->selectRaw('stock_item_id, type, SUM(quantity) as total')
            ->get();

        $rows = [];
        foreach ($itemIds as $id) {
            $rows[$id] = [
                'opening' => round((float) ($opening[$id] ?? 0), 2),
                'received' => round((float) ($received[$id] ?? 0), 2),
                'spoiled' => round((float) $losses->where('stock_item_id', $id)->where('type.value', 'spoiled')->sum('total'), 2),
                'wasted' => round((float) $losses->where('stock_item_id', $id)->where('type.value', 'wasted')->sum('total'), 2),
            ];
        }

        return $rows;
    }

    /**
     * Perkiraan saldo satu barang di stasiun sekarang.
     */
    public function balance(Station $station, int $itemId): float
    {
        return $this->balances($station, [$itemId])[$itemId]['estimate'];
    }

    /**
     * Sisa hitungan terakhir + perkiraan saldo sekarang per barang (ditampilkan ke karyawan di portal).
     *
     * @param  list<int>  $itemIds
     * @return array<int, array{last: float, estimate: float}>
     */
    public function balances(Station $station, array $itemIds): array
    {
        return array_map(fn (array $row) => [
            'last' => $row['opening'],
            'estimate' => round($row['opening'] + $row['received'] - $row['spoiled'] - $row['wasted'], 2),
        ], $this->movementsSinceLastCount($station, $itemIds));
    }

    public function lastCount(Station $station): ?StationCount
    {
        return StationCount::with('employee:id,name')->where('station_id', $station->id)->latest('created_at')->latest('id')->first();
    }

    /**
     * Barang yang wajib dihitung: barang stasiun yang diserahkan gudang sejak hitungan terakhir atau masih bersisa
     * di hitungan itu. Barang yang tidak pernah diminta tidak ikut.
     *
     * @return Collection<int, StockItem>
     */
    public function itemsToCount(Employee $employee): Collection
    {
        $items = $this->supply->itemsFor($employee);
        $rows = $this->movementsSinceLastCount($employee->station, $items->modelKeys());

        return $items->filter(fn (StockItem $item) => $rows[$item->id]['opening'] > 0 || $rows[$item->id]['received'] > 0)->values();
    }

    /**
     * @param  array<int|string, mixed>  $closing  stock_item_id => sisa fisik (wajib untuk semua barang stasiun, 0 boleh)
     */
    public function submit(Employee $employee, array $closing): StationCount
    {
        $outlet = $this->supply->outletFor($employee);
        if ($employee->station_id === null || $outlet === null) {
            throw ValidationException::withMessages(['closing' => 'Kamu belum punya stasiun atau outlet. Hubungi admin.']);
        }
        $station = $employee->station;
        $items = $this->itemsToCount($employee);
        if ($items->isEmpty()) {
            throw ValidationException::withMessages(['closing' => 'Belum ada barang yang diterima stasiunmu sejak hitungan terakhir.']);
        }

        $clean = [];
        foreach ($items as $item) {
            $qty = $closing[$item->id] ?? null;
            if ($qty === null || $qty === '' || ! is_numeric($qty) || $qty < 0) {
                throw ValidationException::withMessages(['closing' => "Isi sisa semua barang (0 jika habis). Belum diisi: {$item->name}."]);
            }
            $clean[$item->id] = round((float) $qty, 2);
        }

        $date = $this->workDate($employee);
        if ($this->countOn($station, $date)) {
            throw ValidationException::withMessages(['closing' => "Sisa stasiun {$station->name} tanggal {$date->translatedFormat('d M')} sudah dihitung."]);
        }

        try {
            return DB::transaction(function () use ($employee, $outlet, $station, $date, $clean) {
                $now = now();
                $rows = $this->movementsSinceLastCount($station, array_keys($clean), $now);
                $count = StationCount::create([
                    'outlet_id' => $outlet->id, 'station_id' => $station->id,
                    'count_date' => $date->toDateString(), 'employee_id' => $employee->id,
                ]);
                foreach ($clean as $itemId => $qty) {
                    $r = $rows[$itemId];
                    $count->items()->create($r + [
                        'stock_item_id' => $itemId,
                        'closing' => $qty,
                        'usage' => round($r['opening'] + $r['received'] - $r['spoiled'] - $r['wasted'] - $qty, 2),
                    ]);
                }
                AuditLog::record('station_count_submitted', "station_count:{$count->id}", "{$station->name} {$date->toDateString()}");

                return $count;
            });
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['closing' => "Sisa stasiun {$station->name} sudah dihitung orang lain barusan."]);
        }
    }
}
