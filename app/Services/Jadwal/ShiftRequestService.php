<?php

namespace App\Services\Jadwal;

use App\Enums\ShiftFillMode;
use App\Models\Employee;
use App\Models\Outlet;
use App\Models\OutletShift;
use App\Models\RequestPeriod;
use App\Models\ScheduleSlot;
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
 * Libur baru ditolak bila kuota libur tim pada tanggal itu sudah penuh (LeaveQuota).
 */
class ShiftRequestService
{
    /**
     * Shift yang bisa di-request: nama shift bermode "dari request karyawan" di outlet aktif
     * (Outlet → Shift), satu per nama, urut sort_order. Shift "otomatis dari karyawan free"
     * (mis. Middle) tidak ikut karena generator mengisinya tanpa melihat request.
     *
     * @return Collection<int, OutletShift>
     */
    public static function requestableShifts(): Collection
    {
        return OutletShift::query()
            ->where('fill_mode', ShiftFillMode::Request)
            ->whereHas('outlet', fn ($q) => $q->where('is_active', true))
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
    public static function choices(): array
    {
        return [...static::requestableShifts()->pluck('name')->all(), ShiftRequest::LEAVE];
    }

    /**
     * Tanggal di bulan tsb yang masih boleh diubah langsung.
     *
     * @return array<string, true> 'Y-m-d' => true
     */
    public function editableDates(int $year, int $month, ?CarbonInterface $now = null): array
    {
        $now ??= now();
        $period = RequestPeriod::forMonth($year, $month);
        if (! $period?->isOpenAt($now)) {
            return [];
        }

        $start = IndonesianCalendar::monthStart($year, $month);
        $generated = $this->generatedDates($year, $month);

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
        $editable = $this->editableDates($year, $month, $now);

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
     * Tolak libur baru pada tanggal yang kuota libur timnya sudah penuh.
     * Baris outlet tim dikunci agar dua karyawan yang menyimpan bersamaan tidak sama-sama lolos.
     *
     * @param  list<string>  $dates
     *
     * @throws ValidationException
     */
    private function ensureLeaveQuota(Employee $employee, array $dates): void
    {
        $quotas = new LeaveQuota;
        $team = LeaveQuota::teamOf($employee);
        $quota = $quotas->quotaFor($team);
        if ($dates === [] || $quota === null) {
            return;
        }

        $outlet = $team ? Outlet::query()->whereKey($team)->lockForUpdate()->first() : null;
        $taken = $quotas->taken($team, $dates, $employee->id);
        $full = array_values(array_filter($dates, fn (string $d) => ($taken[$d] ?? 0) >= $quota));
        if ($full === []) {
            return;
        }

        $days = IndonesianCalendar::compressDays(array_map(fn (string $d) => (int) substr($d, 8, 2), $full));
        throw ValidationException::withMessages(['shifts' => 'Kuota libur '.($outlet ? "tim {$outlet->name}" : 'tim')
            ." sudah penuh pada tanggal {$days} (maks. {$quota} orang/hari). Pilih tanggal lain, atau ajukan perubahan ke admin bila mendesak."]);
    }

    /**
     * Sisa kuota libur tim karyawan per tanggal di bulan tsb (untuk kalender request).
     *
     * @return array{quota: ?int, taken: array<string, int>}
     */
    public function leaveUsage(Employee $employee, int $year, int $month): array
    {
        $quotas = new LeaveQuota;
        $team = LeaveQuota::teamOf($employee);
        $start = IndonesianCalendar::monthStart($year, $month);
        $dates = [];
        for ($day = $start; $day->month === $month; $day = $day->addDay()) {
            $dates[] = $day->toDateString();
        }

        return ['quota' => $quotas->quotaFor($team), 'taken' => $quotas->taken($team, $dates)];
    }

    /**
     * @return array<string, true>
     */
    public function generatedDates(int $year, int $month): array
    {
        $start = IndonesianCalendar::monthStart($year, $month);

        return ScheduleSlot::query()
            ->whereBetween('date', [$start->toDateString(), $start->endOfMonth()->toDateString()])
            ->distinct()
            ->pluck('date')
            ->mapWithKeys(fn ($d) => [$d->toDateString() => true])
            ->all();
    }
}
