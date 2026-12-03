<?php

namespace App\Services\Jadwal;

use App\Enums\ShiftFillMode;
use App\Models\BusinessLine;
use App\Models\Employee;
use App\Models\Outlet;
use App\Models\OutletShift;
use App\Models\RequestPeriod;
use App\Models\ScheduleSlot;
use App\Models\Setting;
use App\Models\ShiftRequest;
use App\Support\IndonesianCalendar;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Kalender request bulanan karyawan. Request hanya bisa diubah langsung bila:
 * jendela request bulan itu sedang dibuka, tanggalnya belum lewat, dan jadwalnya belum digenerate.
 * Selain itu karyawan harus mengajukan perubahan (ShiftChangeService) yang disetujui admin.
 * Libur baru ditolak bila kuota libur (total semua outlet) pada tanggal itu sudah penuh (LeaveQuota).
 * Semua aturan berlaku per lini bisnis karyawan (shift, periode request, kuota, tanggal tergenerate).
 * Lini berstasiun (cafe) boleh memilih beberapa shift per tanggal, disimpan "OP,M1" (lihat ShiftRequest).
 */
class ShiftRequestService
{
    /**
     * Shift yang bisa di-request: nama shift bermode "dari request karyawan" di outlet aktif lini itu
     * (Outlet → Shift), satu per nama, urut sort_order. Shift "otomatis dari karyawan free"
     * (mis. Middle) tidak ikut karena generator mengisinya tanpa melihat request.
     *
     * @return Collection<int, OutletShift>
     */
    public static function requestableShifts(BusinessLine|int|null $line = null): Collection
    {
        $lineId = BusinessLine::resolve($line)->id;

        return OutletShift::query()
            ->where('fill_mode', ShiftFillMode::Request)
            ->whereHas('outlet', fn ($q) => $q->where('is_active', true)->where('business_line_id', $lineId))
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get()
            ->unique('name')
            ->values();
    }

    /**
     * Pilihan yang valid di form request (shift yang bisa di-request + libur).
     *
     * @return list<string>
     */
    public static function choices(BusinessLine|int|null $line = null): array
    {
        return [...static::requestableShifts($line)->pluck('name')->all(), ShiftRequest::LEAVE];
    }

    /**
     * Ubah pilihan form (satu nilai, atau daftar shift untuk lini berstasiun) menjadi nilai kolom shift.
     * Shift diurutkan sesuai urutan pilihan; null = tidak valid.
     *
     * @param  list<string>  $choices  hasil choices()
     */
    public static function normalize(string|array|null $value, array $choices, bool $multiple): ?string
    {
        $values = array_values(array_unique(array_filter(array_map('strval', (array) $value), fn (string $v) => $v !== '')));
        if ($values === []) {
            return '';
        }
        if (array_diff($values, $choices) !== [] || (! $multiple && count($values) > 1)
            || (count($values) > 1 && in_array(ShiftRequest::LEAVE, $values, true))) {
            return null;
        }

        return implode(',', array_values(array_intersect($choices, $values)));
    }

    /**
     * Tanggal di bulan tsb yang masih boleh diubah langsung.
     *
     * @return array<string, true> 'Y-m-d' => true
     */
    public function editableDates(int $year, int $month, ?CarbonInterface $now = null, BusinessLine|int|null $line = null): array
    {
        $now ??= now();
        $period = RequestPeriod::forMonth($year, $month, $line);
        if (! $period?->isOpenAt($now)) {
            return [];
        }

        $start = IndonesianCalendar::monthStart($year, $month);
        $generated = $this->generatedDates($year, $month, $line);

        $dates = [];
        for ($day = $start; $day->month === $month; $day = $day->addDay()) {
            $date = $day->toDateString();
            if ($date > $now->toDateString() && ! isset($generated[$date])) {
                $dates[$date] = true;
            }
        }

        return $dates;
    }

    /**
     * Simpan seluruh bulan sekaligus (semua atau tidak sama sekali).
     *
     * @param  array<string, string>  $choices  'Y-m-d' => shift | '' (kosong = hapus request)
     *
     * @throws ValidationException bila ada perubahan pada tanggal yang terkunci
     */
    public function saveMonth(Employee $employee, int $year, int $month, array $choices, ?CarbonInterface $now = null): int
    {
        $start = IndonesianCalendar::monthStart($year, $month);
        $editable = $this->editableDates($year, $month, $now, $employee->business_line_id);

        return DB::transaction(function () use ($employee, $start, $month, $choices, $editable) {
            $existing = $employee->shiftRequests()
                ->whereBetween('date', [$start->toDateString(), $start->endOfMonth()->toDateString()])
                ->lockForUpdate()
                ->get()
                ->keyBy(fn (ShiftRequest $r) => $r->date->toDateString());

            $changes = [];
            $locked = [];
            for ($day = $start; $day->month === $month; $day = $day->addDay()) {
                $date = $day->toDateString();
                $choice = $choices[$date] ?? '';
                if ($choice === ($existing->get($date)?->shift ?? '')) {
                    continue;
                }
                if (isset($editable[$date])) {
                    $changes[$date] = $choice;
                } else {
                    $locked[] = $day->day;
                }
            }

            if ($locked !== []) {
                throw ValidationException::withMessages(['shifts' => $editable === []
                    ? 'Jendela request bulan ini sedang ditutup. Gunakan "Ajukan perubahan" untuk tanggal tertentu.'
                    : 'Tanggal '.IndonesianCalendar::compressDays($locked).' sudah terkunci (lewat / sudah digenerate). Gunakan "Ajukan perubahan".']);
            }

            $this->ensureLeaveQuota($employee, array_keys(array_filter($changes, fn (string $c) => $c === ShiftRequest::LEAVE)));

            foreach ($changes as $date => $choice) {
                // Hapus lalu buat ulang: created_at = waktu pilihan terbaru (adil untuk antrean kuota libur).
                $existing->get($date)?->delete();
                if ($choice !== '') {
                    $employee->shiftRequests()->create(['date' => $date, 'shift' => $choice]);
                }
            }

            return count($changes);
        });
    }

    /**
     * Tolak libur baru pada tanggal yang kuota libur (total semua outlet) sudah penuh.
     * Baris setting kuota dikunci agar dua karyawan yang menyimpan bersamaan tidak sama-sama lolos.
     *
     * @param  list<string>  $dates
     *
     * @throws ValidationException
     */
    private function ensureLeaveQuota(Employee $employee, array $dates): void
    {
        $line = BusinessLine::resolve($employee->business_line_id);
        $quotas = new LeaveQuota($line);
        $quota = $quotas->quota();
        if ($dates === [] || $quota === null) {
            return;
        }

        Setting::query()->whereKey(Setting::leaveQuotaKey($line))->lockForUpdate()->first();
        $taken = $quotas->taken($dates, $employee->id);
        $full = array_values(array_filter($dates, fn (string $d) => ($taken[$d] ?? 0) >= $quota));
        if ($full === []) {
            return;
        }

        $days = IndonesianCalendar::compressDays(array_map(fn (string $d) => (int) substr($d, 8, 2), $full));
        throw ValidationException::withMessages(['shifts' => "Kuota libur sudah penuh pada tanggal {$days} (maks. {$quota} orang/hari untuk semua outlet). Pilih tanggal lain, atau ajukan perubahan ke admin dengan alasan yang jelas bila mendesak."]);
    }

    /**
     * Pemakaian kuota libur (total semua outlet lini itu) per tanggal di bulan tsb (untuk kalender request).
     *
     * @return array{quota: ?int, taken: array<string, int>}
     */
    public function leaveUsage(int $year, int $month, BusinessLine|int|null $line = null): array
    {
        $quotas = new LeaveQuota($line);
        $start = IndonesianCalendar::monthStart($year, $month);
        $dates = [];
        for ($day = $start; $day->month === $month; $day = $day->addDay()) {
            $dates[] = $day->toDateString();
        }

        return ['quota' => $quotas->quota(), 'taken' => $quotas->taken($dates)];
    }

    /**
     * Tanggal yang sudah punya jadwal di outlet lini itu.
     *
     * @return array<string, true>
     */
    public function generatedDates(int $year, int $month, BusinessLine|int|null $line = null): array
    {
        $start = IndonesianCalendar::monthStart($year, $month);
        $lineId = BusinessLine::resolve($line)->id;

        return ScheduleSlot::query()
            ->whereBetween('date', [$start->toDateString(), $start->endOfMonth()->toDateString()])
            ->whereHas('outlet', fn ($q) => $q->where('business_line_id', $lineId))
            ->distinct()
            ->pluck('date')
            ->mapWithKeys(fn ($d) => [$d->toDateString() => true])
            ->all();
    }
}
