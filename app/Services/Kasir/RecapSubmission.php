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
use App\Services\Stok\Quantity;
use App\Services\Stok\StockLedger;
use Carbon\CarbonImmutable;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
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
 *   barang otomatis (Cup, Cup Teh, Yakult, Madu, Degan Ijo) langsung dicatat dari penjualan shift POS ini
 *   (tanpa sinkron malam; hitung fisik dicatat sesudahnya)
 * - minus / rusak-susut (kolom Minus, barang can_waste, opsional) dicatat terpisah (jenis Waste) dan jadi peringatan rekap
 * - Terpakai barang recap_usage_required (Degan Utuh) wajib diisi; Fisik Cup (stok.recap_physical_pack) wajib:
 *   sisa slop terbuka di meja, dibanding sisa sistem mod isi slop. Kosong = rekap ditolak (pop up di form).
 * - ringkasan stok (stock_summary): terpakai shift ini, susut, sisa sistem, fisik yang diisi petugas
 * - ditandai untuk ditinjau admin (shift tidak masuk gaji sampai ditinjau) bila: ada petugas tidak terjadwal,
 *   rekap susulan, posisi HP di luar radius outlet / lokasi tidak tersedia, transaksi tidak dari POS,
 *   atau shift POS belum ditutup kasir
 * - peringatan saja (warning_reason, shift tetap masuk gaji): online food diisi manual, pemakaian membuat stok minus,
 *   penjualan POS gagal diambil untuk pemakaian otomatis shift, fisik ≠ sisa sistem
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
    ) {}

    /**
     * @param  array<string, mixed>  $amounts  nominal & jam (sudah tervalidasi)
     * @param  list<array{code: string, pin: string}>  $staff  rekan yang mengonfirmasi dengan kode + PIN
     * @param  array{latitude: ?float, longitude: ?float, accuracy: ?float}|null  $location  posisi HP
     * @param  array<int|string, mixed>  $usage  pemakaian stok shift: stock_item_id => jumlah
     * @param  array<int|string, mixed>  $dailyCount  hitung fisik harian (opsional): stock_item_id => jumlah fisik
     * @param  array<int|string, mixed>  $physicalInfo  fisik barang `stok.recap_physical_info` (info saja, stok tidak berubah): stock_item_id => jumlah
     * @param  array<int|string, mixed>  $waste  minus (rusak/susut) shift ini: stock_item_id => jumlah
     *
     * @throws ValidationException
     */
    public function submit(Employee $actor, Outlet $outlet, int $outletShiftId, string $date, array $amounts, array $staff, string $ip, ?array $location = null, array $usage = [], array $dailyCount = [], array $physicalInfo = [], array $waste = []): BookkeepingEntry
    {
        $open = $this->resolver->find($outlet, $outletShiftId, $date)
            ?? throw ValidationException::withMessages(['outlet_shift_id' => 'Shift ini tidak sedang dibuka untuk rekap atau sudah direkap.']);
        $shift = $open['shift'];
        $this->ensureRequiredStock($outlet, $usage, $physicalInfo);
        $physical = $this->physicalInfo($outlet, $physicalInfo);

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

        [$amounts, $posReason, $warnings, $posMenus] = $this->withPosSales($outlet, $shift, $date, $amounts);
        $day = CarbonImmutable::parse($date);
        $autoUsed = $this->autoUsage->forShift($outlet, $day, $posMenus ?? []);
        if ($posMenus === null && PosSales::isEnabledFor($outlet) && AutoUsage::activeOn($outlet, $day)) {
            $warnings[] = 'Pemakaian otomatis POS shift ini tidak tercatat (POS gagal), selisihnya muncul saat opname';
        }

        try {
            [$position, $locationReason] = $this->checkLocation($outlet, $location);
            $reasons = array_filter([
                $open['late'] ? 'Rekap susulan, dikirim '.now()->translatedFormat('d M H:i').' (lewat masa rekap)' : null,
                $unscheduled ? 'Petugas tidak terjadwal di shift ini: '.implode(', ', $unscheduled) : null,
                $locationReason,
                $posReason,
            ]);

            return DB::transaction(function () use ($actor, $outlet, $shift, $date, $day, $amounts, $participants, $reasons, $position, $warnings, $usage, $dailyCount, $autoUsed, $physical, $waste) {
                // Pemakaian & rusak/susut dulu, lalu hitung fisik: hitungan fisik jadi patokan terakhir stok degan.
                $negative = [
                    ...$this->ledger->recordShiftUsage($outlet, $day, $shift->id, $usage, $actor),
                    ...$this->ledger->recordShiftAutomaticUsage($outlet, $day, $shift->id, $autoUsed),
                ];
                [$wasteNegative, $wasted] = $this->ledger->recordShiftWaste($outlet, $day, $shift->id, $waste, $actor);
                // Barang yang sudah minus dari pemakaian lalu ditambah rusak/susut: tampilkan saldo akhirnya saja.
                foreach ($wasteNegative as $line) {
                    $name = Str::beforeLast($line, ' (');
                    $negative = [...array_filter($negative, fn (string $l) => Str::beforeLast($l, ' (') !== $name), $line];
                }
                [$summary, $mismatch] = $this->stockSummary($outlet, $usage, $autoUsed, $physical, $dailyCount, $waste);
                $this->ledger->recordDailyCount($outlet, $day, $shift->id, $dailyCount, $actor);
                if ($wasted) {
                    $warnings[] = 'Minus (rusak/susut): '.implode(', ', $wasted);
                }
                if ($negative) {
                    $warnings[] = 'Stok jadi minus setelah pemakaian: '.implode(', ', $negative).' (barang masuk belum dicatat PIC?)';
                }
                if ($mismatch) {
                    $warnings[] = 'Fisik beda dengan sisa sistem: '.implode(', ', $mismatch);
                }

                $entry = BookkeepingEntry::create($amounts + $position + [
                    'outlet_id' => $outlet->id,
                    'outlet_shift_id' => $shift->id,
                    'entry_date' => $date,
                    'employee_id' => $participants[0]['employee_id'],
                    'submitted_by_employee_id' => $actor->id,
                    // Semua rekap portal menunggu krosscek manajer & persetujuan owner sebelum masuk gaji.
                    'is_flagged' => true,
                    'flag_reason' => $reasons ? implode(' · ', $reasons) : null,
                    'warning_reason' => $warnings ? implode(' · ', $warnings) : null,
                    'physical_info' => $physical ? StockItem::whereKey(array_keys($physical))->pluck('name', 'id')
                        ->mapWithKeys(fn (string $name, int $id) => [$name => $physical[$id]])->all() : null,
                    'stock_summary' => $summary ?: null,
                ]);
                $entry->participants()->createMany($participants);

                return $entry;
            });
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['outlet_shift_id' => 'Shift ini sudah direkap. Hubungi admin bila perlu koreksi.']);
        }
    }

    /**
     * Isian stok wajib, dicek sekaligus (semua kesalahan tampil di pop up form):
     * - Terpakai barang recap_usage_required (mis. Degan Utuh), kecuali barang otomatis POS; 0 boleh.
     * - Fisik barang `stok.recap_physical_pack` (Cup): sisa slop yang dibuka di meja, 0 s.d. isi 1 slop.
     *
     * @param  array<int|string, mixed>  $usage
     * @param  array<int|string, mixed>  $physical
     *
     * @throws ValidationException
     */
    private function ensureRequiredStock(Outlet $outlet, array $usage, array $physical): void
    {
        $empty = fn ($qty) => $qty === null || $qty === '';
        $packs = config('stok.recap_physical_pack');
        $errors = [];
        foreach (StockItem::active()->forLine($outlet)->where('recap_usage_required', true)->ordered()->get() as $item) {
            if (! AutoUsage::covers($item, $outlet) && $empty($usage[$item->id] ?? null)) {
                $errors["usage.{$item->id}"] = "Terpakai {$item->name} wajib diisi (isi 0 bila tidak ada yang terpakai).";
            }
        }
        foreach (StockItem::active()->forLine($outlet)->whereIn('name', array_keys($packs))->get(['id', 'name']) as $item) {
            $pack = $packs[$item->name];
            if ($empty($physical[$item->id] ?? null)) {
                $errors["physical.{$item->id}"] = "Fisik {$item->name} wajib diisi: hitung sisa {$item->name} di slop yang terbuka di meja.";
            } elseif ((float) $physical[$item->id] > $pack) {
                $errors["physical.{$item->id}"] = "Fisik {$item->name} diisi sisa slop yang terbuka saja (0–{$pack}), bukan total gudang.";
            }
        }
        if ($errors) {
            throw ValidationException::withMessages($errors);
        }
    }

    /**
     * Fisik barang `stok.recap_physical_info` (Cup, Cup Teh, Yakult, Madu) dan `stok.recap_physical_pack` lini outlet;
     * yang kosong/lain dibuang.
     *
     * @param  array<int|string, mixed>  $physical
     * @return array<int, float> stock_item_id => jumlah
     */
    private function physicalInfo(Outlet $outlet, array $physical): array
    {
        $physical = array_filter($physical, fn ($qty) => $qty !== null && $qty !== '');
        if ($physical === []) {
            return [];
        }
        $names = array_unique([...config('stok.recap_physical_info'), ...array_keys(config('stok.recap_physical_pack'))]);
        $ids = StockItem::forLine($outlet)->whereIn('name', $names)->whereKey(array_keys($physical))->pluck('id');

        return $ids->mapWithKeys(fn (int $id) => [$id => (float) $physical[$id]])->all();
    }

    /**
     * Fisik cocok dengan sisa sistem? Barang slop (Cup): fisik = sisa di slop terbuka, jadi dibanding sisa mod isi slop
     * (sisa 186, slop 50 → 36; sisa 150 → 0 atau 50).
     */
    public static function physicalMatches(float $fisik, float $sisa, ?int $pack = null): bool
    {
        if ($pack === null) {
            return abs($fisik - $sisa) < 0.005;
        }
        $expected = fmod($sisa, $pack);

        return abs($fisik - $expected) < 0.005 || (abs($expected) < 0.005 && abs($fisik - $pack) < 0.005);
    }

    /**
     * Ringkasan stok shift ini (dipanggil sesudah pemakaian, sebelum hitung fisik harian): barang info fisik,
     * barang yang terpakai, dan barang yang dihitung. Sisa = saldo sistem saat itu; fisik = isian petugas.
     *
     * @param  array<int|string, mixed>  $usage  pemakaian manual
     * @param  array<int, float>  $autoUsed  pemakaian otomatis POS shift ini
     * @param  array<int, float>  $physical  fisik info
     * @param  array<int|string, mixed>  $dailyCount  hitung fisik harian
     * @param  array<int|string, mixed>  $waste  rusak/susut
     * @return array{0: array<string, array{unit: string, terpakai: float, susut?: float, sisa: float, fisik: ?float, pack?: int}>, 1: list<string>} [ringkasan per nama barang, barang yang fisiknya beda]
     */
    private function stockSummary(Outlet $outlet, array $usage, array $autoUsed, array $physical, array $dailyCount, array $waste = []): array
    {
        $filled = fn (array $values) => array_filter($values, fn ($qty) => $qty !== null && $qty !== '' && (float) $qty > 0);
        $counted = array_filter($dailyCount, fn ($qty) => $qty !== null && $qty !== '');
        $fisik = array_map('floatval', $counted) + $physical;
        $waste = array_map('floatval', $filled($waste));
        $packs = config('stok.recap_physical_pack');
        $ids = array_unique([...array_keys($filled($usage)), ...array_keys($filled($autoUsed)), ...array_keys($waste), ...array_keys($fisik)]);
        $items = StockItem::query()->forLine($outlet)
            ->where(fn ($q) => $q->whereKey($ids)->orWhereIn('name', [...config('stok.recap_physical_info'), ...array_keys($packs)]))
            ->ordered()->get(['id', 'name', 'unit']);
        $levels = DB::table('stock_levels')->where('outlet_id', $outlet->id)->whereIn('stock_item_id', $items->pluck('id'))->pluck('quantity', 'stock_item_id');

        $summary = [];
        $mismatch = [];
        foreach ($items as $item) {
            $sisa = (float) ($levels[$item->id] ?? 0);
            $physicalQty = $fisik[$item->id] ?? null;
            $pack = $packs[$item->name] ?? null;
            $summary[$item->name] = array_filter([
                'unit' => $item->unit,
                'terpakai' => (float) ($usage[$item->id] ?? 0) + ($autoUsed[$item->id] ?? 0),
                'susut' => $waste[$item->id] ?? null,
                'sisa' => $sisa,
                'fisik' => $physicalQty,
                'pack' => $pack,
            ], fn ($v, string $k) => ! in_array($k, ['susut', 'pack'], true) || $v !== null, ARRAY_FILTER_USE_BOTH);
            if ($physicalQty !== null && ! self::physicalMatches($physicalQty, $sisa, $pack)) {
                $mismatch[] = $pack
                    ? "{$item->name} (sisa slop di meja seharusnya ".Quantity::format(fmod($sisa, $pack)).' → fisik '.Quantity::format($physicalQty).')'
                    : "{$item->name} (sistem ".Quantity::format($sisa).' → fisik '.Quantity::format($physicalQty).')';
            }
        }

        return [$summary, $mismatch];
    }

    /**
     * Ganti total transaksi & online food dengan angka POS bila outlet terhubung ke POS.
     *
     * @param  array<string, mixed>  $amounts
     * @return array{0: array<string, mixed>, 1: ?string, 2: list<string>, 3: ?array<string, float>} [nominal, alasan ditandai, peringatan, porsi per menu POS (null = POS tidak tersedia)]
     */
    private function withPosSales(Outlet $outlet, OutletShift $shift, string $date, array $amounts): array
    {
        $typedOnline = array_filter(array_intersect_key($amounts, BookkeepingEntry::ONLINE_FIELDS), fn ($v) => (int) $v > 0) !== [];
        if (! PosSales::isEnabledFor($outlet)) {
            return [$amounts, null, $typedOnline ? ['Online food diisi manual (outlet belum terhubung POS)'] : [], null];
        }

        try {
            $sales = $this->posSales->forShift($outlet, $shift, $date);
        } catch (PosUnavailableException $e) {
            return [$amounts, 'Transaksi diisi manual, POS gagal: '.$e->getMessage(), $typedOnline ? ['Online food diisi manual karena POS gagal'] : [], null];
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
            $sales['items'],
        ];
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
