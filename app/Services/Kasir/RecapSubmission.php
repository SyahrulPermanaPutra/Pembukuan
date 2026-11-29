<?php

namespace App\Services\Kasir;

use App\Exceptions\PosUnavailableException;
use App\Models\BookkeepingEntry;
use App\Models\BookkeepingEntryEmployee;
use App\Models\Employee;
use App\Models\Outlet;
use App\Models\OutletShift;
use App\Models\ScheduleSlot;
use App\Services\Absensi\Geofence;
use App\Services\Auth\EmployeePinVerifier;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Menyimpan rekap pembukuan satu shift beserta petugas yang bertugas.
 * - Pengirim = karyawan yang login di portal (otomatis petugas pertama).
 *   Rekan satu shift mengonfirmasi dengan kode + PIN.
 * - shift & tanggal kerja divalidasi server (RecapShiftResolver)
 * - total transaksi diambil dari POS XenPOS bila outlet terhubung (input karyawan diabaikan);
 *   POS gagal → angka dari form dipakai dan rekap ditandai
 * - ditandai untuk ditinjau admin bila: ada petugas tidak terjadwal, rekap susulan,
 *   posisi HP di luar radius outlet / lokasi tidak tersedia, transaksi tidak dari POS,
 *   atau shift POS belum ditutup kasir
 * - 1 rekap per (outlet, tanggal, shift); 1 orang dibayar maks. 1x per (tanggal, shift)
 */
class RecapSubmission
{
    public function __construct(
        private RecapShiftResolver $resolver,
        private EmployeePinVerifier $verifier,
        private Geofence $geofence,
        private PosSales $posSales,
    ) {}

    /**
     * @param  array<string, mixed>  $amounts  nominal & jam (sudah tervalidasi)
     * @param  list<array{code: string, pin: string}>  $staff  rekan yang mengonfirmasi dengan kode + PIN
     * @param  array{latitude: ?float, longitude: ?float, accuracy: ?float}|null  $location  posisi HP
     *
     * @throws ValidationException
     */
    public function submit(Employee $actor, Outlet $outlet, int $outletShiftId, string $date, array $amounts, array $staff, string $ip, ?array $location = null): BookkeepingEntry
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

        [$amounts, $posReason] = $this->withPosSales($outlet, $shift, $date, $amounts);

        try {
            [$position, $locationReason] = $this->checkLocation($outlet, $location);
            $reasons = array_filter([
                $open['late'] ? 'Rekap susulan, dikirim '.now()->translatedFormat('d M H:i').' (lewat masa rekap)' : null,
                $unscheduled ? 'Petugas tidak terjadwal di shift ini: '.implode(', ', $unscheduled) : null,
                $locationReason,
                $posReason,
            ]);

            return DB::transaction(function () use ($actor, $outlet, $shift, $date, $amounts, $participants, $reasons, $position) {
                $entry = BookkeepingEntry::create($amounts + $position + [
                    'outlet_id' => $outlet->id,
                    'outlet_shift_id' => $shift->id,
                    'entry_date' => $date,
                    'employee_id' => $participants[0]['employee_id'],
                    'submitted_by_employee_id' => $actor->id,
                    'is_flagged' => $reasons !== [],
                    'flag_reason' => $reasons ? implode(' · ', $reasons) : null,
                ]);
                $entry->participants()->createMany($participants);

                return $entry;
            });
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['outlet_shift_id' => 'Shift ini sudah direkap. Hubungi admin bila perlu koreksi.']);
        }
    }

    /**
     * Ganti total transaksi dengan angka POS bila outlet terhubung ke POS.
     *
     * @param  array<string, mixed>  $amounts
     * @return array{0: array<string, mixed>, 1: ?string} [nominal, alasan ditandai]
     */
    private function withPosSales(Outlet $outlet, OutletShift $shift, string $date, array $amounts): array
    {
        if (! PosSales::isEnabledFor($outlet)) {
            return [$amounts, null];
        }

        try {
            $sales = $this->posSales->forShift($outlet, $shift, $date);
        } catch (PosUnavailableException $e) {
            return [$amounts, 'Transaksi diisi manual, POS gagal: '.$e->getMessage()];
        }

        // POS mencatat penjualan lewat metode ini, tetapi kolomnya di rekap 0 → kemungkinan lupa diisi.
        $missing = [];
        foreach (BookkeepingEntry::NON_CASH_FIELDS as $field => $posMethod) {
            $posAmount = (int) ($sales['payments'][$posMethod] ?? 0);
            if ($posAmount > 0 && (int) ($amounts[$field] ?? 0) === 0) {
                $missing[] = BookkeepingEntry::RECEIPT_FIELDS[$field].' (POS Rp'.number_format($posAmount, 0, ',', '.').')';
            }
        }
        $reasons = array_filter([
            $sales['open'] ? 'Shift POS belum ditutup kasir saat rekap dikirim' : null,
            $missing ? 'Kolom kosong padahal ada penjualan di POS: '.implode(', ', $missing) : null,
        ]);

        return [
            ['transaksi' => $sales['transaksi'], 'pos_synced_at' => now(), 'pos_transaction_count' => $sales['count']] + $amounts,
            $reasons ? implode(' · ', $reasons) : null,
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
