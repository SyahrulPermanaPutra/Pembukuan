<?php

namespace App\Services\Kasir;

use App\Exceptions\PosUnavailableException;
use App\Models\BookkeepingEntry;
use App\Models\BookkeepingEntryEmployee;
use App\Models\Employee;
use App\Models\Outlet;
use App\Models\OutletShift;
use App\Models\ScheduleSlot;
use App\Models\StockItem;
use App\Services\Absensi\Geofence;
use App\Services\Auth\EmployeePinVerifier;
use App\Services\Stok\AutoUsage;
use App\Services\Stok\PosItemSalesSync;
use App\Services\Stok\StockLedger;
use Carbon\CarbonImmutable;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Menyimpan rekap pembukuan satu shift beserta petugas yang bertugas.
 * - Pengirim = karyawan yang login di portal (otomatis petugas pertama).
 *   Rekan satu shift mengonfirmasi dengan kode + PIN.
 * - shift & tanggal kerja divalidasi server (RecapShiftResolver)
 * - total transaksi & GoFood/GrabFood/ShopeeFood diambil dari POS XenPOS bila outlet terhubung
 *   (input karyawan diabaikan; admin hanya memberi catatan per online food). POS gagal → angka dari form
 *   dipakai dan rekap ditandai. Karyawan mengisi cash, QRIS, TF pesanan.
 * - pemakaian stok shift (semua petugas, bukan hanya PIC) dan hitung fisik harian degan (opsional) ikut disimpan;
 *   barang otomatis yang dihitung (Degan Ijo): penjualan POS hari itu dicatat dulu (AutoUsage::recordBeforeCount)
 * - ditandai untuk ditinjau admin (shift tidak masuk gaji sampai ditinjau) bila: ada petugas tidak terjadwal,
 *   rekap susulan, posisi HP di luar radius outlet / lokasi tidak tersedia, transaksi tidak dari POS,
 *   atau shift POS belum ditutup kasir
 * - peringatan saja (warning_reason, shift tetap masuk gaji): online food diisi manual, pemakaian membuat stok minus,
 *   penjualan POS gagal diambil saat hitung fisik barang otomatis
 * - 1 rekap per (outlet, tanggal, shift); 1 orang dibayar maks. 1x per (tanggal, shift)
 */
class RecapSubmission
{
    public function __construct(
        private RecapShiftResolver $resolver,
        private EmployeePinVerifier $verifier,
        private Geofence $geofence,
        private PosSales $posSales,
        private StockLedger $ledger,
        private AutoUsage $autoUsage,
        private PosItemSalesSync $posItemSales,
    ) {}

    /**
     * @param  array<string, mixed>  $amounts  nominal & jam (sudah tervalidasi)
     * @param  list<array{code: string, pin: string}>  $staff  rekan yang mengonfirmasi dengan kode + PIN
     * @param  array{latitude: ?float, longitude: ?float, accuracy: ?float}|null  $location  posisi HP
     * @param  array<int|string, mixed>  $usage  pemakaian stok shift: stock_item_id => jumlah
     * @param  array<int|string, mixed>  $dailyCount  hitung fisik harian (opsional): stock_item_id => jumlah fisik
     * @param  array<int|string, mixed>  $physicalInfo  fisik Cup & Cup Teh (info saja, stok tidak berubah): stock_item_id => jumlah
     *
     * @throws ValidationException
     */
    public function submit(Employee $actor, Outlet $outlet, int $outletShiftId, string $date, array $amounts, array $staff, string $ip, ?array $location = null, array $usage = [], array $dailyCount = [], array $physicalInfo = []): BookkeepingEntry
    {
        $open = $this->resolver->find($outlet, $outletShiftId, $date)
            ?? throw ValidationException::withMessages(['outlet_shift_id' => 'Shift ini tidak sedang dibuka untuk rekap atau sudah direkap.']);
        $shift = $open['shift'];

        // Karyawan yang login di portal sudah terverifikasi: otomatis petugas pertama.
        $employees = [$actor->id => $actor];
        $errors = [];
        foreach ($staff as $i => $row) {
            ['employee' => $employee, 'error' => $error] = $this->verifier->verify($row['code'], $row['pin'], $ip, 'recap');
            if ($error) {
                $errors["staff.{$i}.code"] = $error;
            } elseif (isset($employees[$employee->id])) {
                $errors["staff.{$i}.code"] = "{$employee->code} dimasukkan dua kali.";
            } else {
                $employees[$employee->id] = $employee;
            }
        }
        if ($errors) {
            throw ValidationException::withMessages($errors);
        }

        // Slot jadwal orang-orang ini di outlet tsb pada tanggal kerja (termasuk shift middle yang ikut rekap).
        $slots = ScheduleSlot::query()->with('outletShift')
            ->where('outlet_id', $outlet->id)
            ->where('date', $date)
            ->whereIn('employee_id', array_keys($employees))
            ->get()
            ->groupBy('employee_id');

        $participants = [];
        $unscheduled = [];
        foreach ($employees as $employee) {
            $own = $slots->get($employee->id, collect());
            $slot = $own->firstWhere('outlet_shift_id', $shift->id)
                ?? $own->first(fn (ScheduleSlot $s) => ! $s->outletShift->requires_recap);
            if (! $slot) {
                $unscheduled[] = $employee->code;
            }
            $participants[] = [
                'employee_id' => $employee->id,
                'outlet_shift_id' => $slot?->outlet_shift_id ?? $shift->id,
                'work_date' => $date,
                'schedule_slot_id' => $slot?->id,
                'is_scheduled' => $slot !== null,
                'confirmed_at' => now(),
            ];
        }

        $alreadyPaid = BookkeepingEntryEmployee::query()->where('work_date', $date)
            ->where(function ($q) use ($participants) {
                foreach ($participants as $p) {
                    $q->orWhere(fn ($q) => $q->where('employee_id', $p['employee_id'])->where('outlet_shift_id', $p['outlet_shift_id']));
                }
            })
            ->with('employee:id,code')->get();
        if ($alreadyPaid->isNotEmpty()) {
            throw ValidationException::withMessages(['staff' => $alreadyPaid->pluck('employee.code')->implode(', ').' sudah tercatat bertugas di shift ini pada rekap lain.']);
        }

        [$amounts, $posReason, $warnings] = $this->withPosSales($outlet, $shift, $date, $amounts);
        [$autoCounted, $autoWarning] = $this->syncAutoCountedSales($outlet, $date, $dailyCount);
        if ($autoWarning) {
            $warnings[] = $autoWarning;
        }

        try {
            [$position, $locationReason] = $this->checkLocation($outlet, $location);
            $reasons = array_filter([
                $open['late'] ? 'Rekap susulan, dikirim '.now()->translatedFormat('d M H:i').' (lewat masa rekap)' : null,
                $unscheduled ? 'Petugas tidak terjadwal di shift ini: '.implode(', ', $unscheduled) : null,
                $locationReason,
                $posReason,
            ]);

            return DB::transaction(function () use ($actor, $outlet, $shift, $date, $amounts, $participants, $reasons, $position, $warnings, $usage, $dailyCount, $autoCounted, $physicalInfo) {
                $day = CarbonImmutable::parse($date);
                // Pemakaian dulu, lalu hitung fisik: hitungan fisik jadi patokan terakhir stok degan.
                $negative = $this->ledger->recordShiftUsage($outlet, $day, $shift->id, $usage, $actor);
                if ($autoCounted) {
                    $this->autoUsage->recordBeforeCount($outlet, $day, $autoCounted);
                }
                $this->ledger->recordDailyCount($outlet, $day, $shift->id, $dailyCount, $actor);
                if ($negative) {
                    $warnings[] = 'Stok jadi minus setelah pemakaian: '.implode(', ', $negative).' (barang masuk belum dicatat PIC?)';
                }

                $entry = BookkeepingEntry::create($amounts + $position + [
                    'outlet_id' => $outlet->id,
                    'outlet_shift_id' => $shift->id,
                    'entry_date' => $date,
                    'employee_id' => $participants[0]['employee_id'],
                    'submitted_by_employee_id' => $actor->id,
                    'is_flagged' => $reasons !== [],
                    'flag_reason' => $reasons ? implode(' · ', $reasons) : null,
                    'warning_reason' => $warnings ? implode(' · ', $warnings) : null,
                    'physical_info' => $this->physicalInfo($physicalInfo),
                ]);
                $entry->participants()->createMany($participants);

                return $entry;
            });
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['outlet_shift_id' => 'Shift ini sudah direkap. Hubungi admin bila perlu koreksi.']);
        }
    }

    /**
     * Fisik barang `stok.recap_physical_info` (Cup, Cup Teh) sebagai nama barang => jumlah; yang kosong/lain dibuang.
     *
     * @param  array<int|string, mixed>  $physical
     * @return array<string, float>|null
     */
    private function physicalInfo(array $physical): ?array
    {
        $physical = array_filter($physical, fn ($qty) => $qty !== null && $qty !== '');
        if ($physical === []) {
            return null;
        }
        $names = StockItem::whereIn('name', config('stok.recap_physical_info'))->whereKey(array_keys($physical))->pluck('name', 'id');

        return $names->mapWithKeys(fn (string $name, int $id) => [$name => (float) $physical[$id]])->all() ?: null;
    }

    /**
     * Ganti total transaksi & online food dengan angka POS bila outlet terhubung ke POS.
     *
     * @param  array<string, mixed>  $amounts
     * @return array{0: array<string, mixed>, 1: ?string, 2: list<string>} [nominal, alasan ditandai, peringatan]
     */
    private function withPosSales(Outlet $outlet, OutletShift $shift, string $date, array $amounts): array
    {
        $typedOnline = array_filter(array_intersect_key($amounts, BookkeepingEntry::ONLINE_FIELDS), fn ($v) => (int) $v > 0) !== [];
        if (! PosSales::isEnabledFor($outlet)) {
            return [$amounts, null, $typedOnline ? ['Online food diisi manual (outlet belum terhubung POS)'] : []];
        }

        try {
            $sales = $this->posSales->forShift($outlet, $shift, $date);
        } catch (PosUnavailableException $e) {
            return [$amounts, 'Transaksi diisi manual, POS gagal: '.$e->getMessage(), $typedOnline ? ['Online food diisi manual karena POS gagal'] : []];
        }

        // POS mencatat penjualan QRIS, tetapi kolomnya di rekap 0 → kemungkinan lupa diisi.
        $missing = [];
        $posQris = (int) ($sales['payments'][BookkeepingEntry::NON_CASH_FIELDS['qris']] ?? 0);
        if ($posQris > 0 && (int) ($amounts['qris'] ?? 0) === 0) {
            $missing[] = 'QRIS (POS Rp'.number_format($posQris, 0, ',', '.').')';
        }
        $reasons = array_filter([
            $sales['open'] ? 'Shift POS belum ditutup kasir saat rekap dikirim' : null,
            $missing ? 'Kolom kosong padahal ada penjualan di POS: '.implode(', ', $missing) : null,
        ]);

        return [
            ['transaksi' => $sales['transaksi'], 'pos_synced_at' => now(), 'pos_transaction_count' => $sales['count']]
            + PosSales::onlineAmounts($sales['payments']) + $amounts,
            $reasons ? implode(' · ', $reasons) : null,
            [],
        ];
    }

    /**
     * Barang otomatis (dari POS) yang ikut dihitung fisik: sinkron penjualan POS hari itu dulu (di luar transaksi DB).
     *
     * @param  array<int|string, mixed>  $dailyCount
     * @return array{0: list<int>, 1: ?string} [barang yang penjualannya dicatat sebelum hitung, peringatan]
     */
    private function syncAutoCountedSales(Outlet $outlet, string $date, array $dailyCount): array
    {
        $counted = array_keys(array_filter($dailyCount, fn ($qty) => $qty !== null && $qty !== ''));
        $items = StockItem::whereKey($counted)->get()->filter(fn (StockItem $item) => AutoUsage::covers($item, $outlet));
        if ($items->isEmpty()) {
            return [[], null];
        }

        try {
            $day = CarbonImmutable::parse($date);
            $this->posItemSales->sync($outlet, $day, $day);
        } catch (PosUnavailableException $e) {
            return [[], 'Penjualan POS gagal diambil saat hitung fisik '.$items->pluck('name')->implode(', ').': penjualan hari ini masuk ke selisih hitung ('.$e->getMessage().')'];
        }

        return [$items->pluck('id')->all(), null];
    }

    /**
     * Posisi HP saat rekap dikirim dibanding titik outlet. Outlet tanpa koordinat tidak dicek.
     *
     * @param  array{latitude: ?float, longitude: ?float, accuracy: ?float}|null  $location
     * @return array{0: array<string, mixed>, 1: ?string} [kolom posisi, alasan ditandai]
     */
    private function checkLocation(Outlet $outlet, ?array $location): array
    {
        $lat = $location['latitude'] ?? null;
        $lng = $location['longitude'] ?? null;
        if (! $outlet->hasCoordinates()) {
            return [['latitude' => $lat, 'longitude' => $lng], null];
        }

        $check = $this->geofence->check($outlet, $lat, $lng, $location['accuracy'] ?? null);
        $position = ['latitude' => $lat, 'longitude' => $lng, 'distance_m' => $check['distance_m']];

        $reason = match (true) {
            $check['distance_m'] === null => 'Lokasi HP tidak tersedia saat rekap dikirim',
            ! $check['inside'] => "Rekap dikirim di luar outlet (±{$check['distance_m']} m dari titik outlet)",
            default => $check['flag'],
        };

        return [$position, $reason];
    }

    /**
     * Karyawan yang terjadwal di shift tsb (untuk ditampilkan di form).
     *
     * @return Collection<int, Employee>
     */
    public function scheduledFor(int $outletShiftId, string $date)
    {
        return Employee::query()
            ->whereIn('id', ScheduleSlot::query()->where('outlet_shift_id', $outletShiftId)->where('date', $date)->whereNotNull('employee_id')->select('employee_id'))
            ->orderBy('code')
            ->get(['id', 'code', 'name']);
    }
}
