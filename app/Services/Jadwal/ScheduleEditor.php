<?php

namespace App\Services\Jadwal;

use App\Enums\ScheduleNoteType;
use App\Enums\ScheduleSlotStatus;
use App\Enums\VisibilityMode;
use App\Models\Attendance;
use App\Models\AuditLog;
use App\Models\BookkeepingEntryEmployee;
use App\Models\BusinessLine;
use App\Models\Employee;
use App\Models\Outlet;
use App\Models\ScheduleNote;
use App\Models\ScheduleSlot;
use App\Models\ScheduleVisibility;
use App\Support\IndonesianCalendar;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Edit manual jadwal satu tanggal oleh admin (port dari admin_schedule_edit).
 */
class ScheduleEditor
{
    /**
     * Pastikan jumlah baris slot sesuai kapasitas terbaru tiap shift outlet
     * (mis. kapasitas dinaikkan setelah generate). Hanya untuk lini yang tanggal itu sudah digenerate.
     * Lini berstasiun: kebutuhan per stasiun (hari biasa / akhir pekan).
     */
    public function ensureSlots(string $date): int
    {
        $generatedLines = ScheduleSlot::query()->where('schedule_slots.date', $date)
            ->join('outlets', 'outlets.id', '=', 'schedule_slots.outlet_id')
            ->distinct()->pluck('outlets.business_line_id')->flip();
        if ($generatedLines->isEmpty()) {
            return 0;
        }

        $existing = ScheduleSlot::query()->where('date', $date)
            ->selectRaw('outlet_shift_id, station_id, COUNT(*) as n')->groupBy('outlet_shift_id', 'station_id')
            ->get()->mapWithKeys(fn ($r) => [$r->outlet_shift_id.'|'.$r->station_id => (int) $r->n]);
        $day = CarbonImmutable::parse($date);

        $created = 0;
        $add = function (Outlet $outlet, $shift, ?int $stationId, int $capacity) use ($existing, $date, &$created) {
            for ($i = $existing[$shift->id.'|'.$stationId] ?? 0; $i < $capacity; $i++) {
                ScheduleSlot::create(['outlet_id' => $outlet->id, 'outlet_shift_id' => $shift->id, 'station_id' => $stationId, 'date' => $date, 'status' => ScheduleSlotStatus::Empty]);
                $created++;
            }
        };

        foreach (Outlet::active()->with(['shifts.stationCapacities', 'businessLine'])->get() as $outlet) {
            if (! $generatedLines->has($outlet->business_line_id)) {
                continue;
            }
            $stationMode = $outlet->businessLine->usesStations();
            foreach ($outlet->shifts as $shift) {
                if (! $stationMode) {
                    $add($outlet, $shift, null, $shift->capacity);

                    continue;
                }
                foreach ($shift->stationCapacities as $need) {
                    $add($outlet, $shift, $need->station_id, $need->capacityOn($day));
                }
            }
        }

        return $created;
    }

    /**
     * Hapus seluruh jadwal + catatan generate satu bulan (mis. tergenerate sebelum request dibuka),
     * lalu sembunyikan dari karyawan. Ditolak bila sudah ada absen / rekap yang terhubung ke slotnya.
     *
     * @return int jumlah slot yang dihapus
     *
     * @throws ValidationException
     */
    public function clearMonth(int $year, int $month, BusinessLine|int|null $line = null): int
    {
        $line = BusinessLine::resolve($line);
        $start = IndonesianCalendar::monthStart($year, $month);
        $range = [$start->toDateString(), $start->endOfMonth()->toDateString()];

        return DB::transaction(function () use ($year, $month, $range, $line) {
            $slots = ScheduleSlot::query()->whereBetween('date', $range)
                ->whereIn('outlet_id', Outlet::query()->select('id')->where('business_line_id', $line->id));
            $slotIds = (clone $slots)->select('id');
            if (Attendance::query()->whereIn('schedule_slot_id', $slotIds)->exists()
                || BookkeepingEntryEmployee::query()->whereIn('schedule_slot_id', $slotIds)->exists()) {
                throw ValidationException::withMessages(['month' => 'Jadwal bulan ini sudah dipakai untuk absen / rekap, jadi tidak bisa dihapus. Ubah per tanggal lewat Edit Jadwal.']);
            }

            $deleted = $slots->delete();
            ScheduleNote::query()->whereBetween('date', $range)->forLine($line)->delete();
            ScheduleVisibility::put($year, $month, $line, ['mode' => VisibilityMode::Hidden, 'date_from' => null, 'date_to' => null]);
            AuditLog::record('schedule_cleared', sprintf('%04d-%02d', $year, $month).($line->isDefault() ? '' : " {$line->code}"), "{$deleted} slot dihapus");

            return $deleted;
        });
    }

    /**
     * Karyawan dinonaktifkan (berhenti kerja): kosongkan slotnya mulai hari ini yang belum ia absen masuk,
     * agar tidak ikut jadwal yang sudah digenerate. Slot masa lalu / yang sudah diabsen tetap (dasar gaji).
     *
     * @return int jumlah slot yang dikosongkan
     */
    public function releaseFutureSlots(Employee $employee): int
    {
        return DB::transaction(function () use ($employee) {
            $slots = ScheduleSlot::query()->with(['outlet', 'outletShift'])
                ->where('employee_id', $employee->id)
                ->where('date', '>=', today()->toDateString())
                ->whereDoesntHave('attendances')
                ->lockForUpdate()->get();

            foreach ($slots as $slot) {
                $slot->update([
                    'employee_id' => null,
                    'status' => ScheduleSlotStatus::Empty,
                    'note' => 'Dikosongkan: karyawan dinonaktifkan',
                    'adjusted_by' => 'admin',
                ]);
                ScheduleNote::log($slot->date->toDateString(), ScheduleNoteType::Shortage,
                    "{$employee->code} dinonaktifkan; {$slot->outletShift->label} di {$slot->outlet->name} kosong, perlu pengganti.",
                    $slot->outlet_id, $employee->id);
            }

            return $slots->count();
        });
    }

    /**
     * @param  array<int, int|null>  $assignments  slot_id => employee_id (null = kosongkan)
     * @param  array<int, array{before?: int, after?: int}>  $overtime  slot_id => lembur sebelum/sesudah shift (menit)
     * @return int jumlah slot yang berubah
     *
     * @throws ValidationException bila satu orang ditaruh dua kali di shift yang sama, di dua outlet berbeda di hari
     *                             yang sama, atau di outlet lini bisnis lain
     */
    public function apply(string $date, array $assignments, array $overtime = []): int
    {
        return DB::transaction(function () use ($date, $assignments, $overtime) {
            $slots = ScheduleSlot::query()->with(['outlet', 'outletShift', 'employee'])->where('date', $date)
                ->lockForUpdate()->get()->keyBy('id');

            // Validasi seluruh hasil akhir dulu (satu orang = maks. satu slot per shift per hari).
            $final = $slots->map(fn (ScheduleSlot $s) => array_key_exists($s->id, $assignments)
                ? ($assignments[$s->id] ? (int) $assignments[$s->id] : null)
                : $s->employee_id);
            $duplicates = $slots->filter(fn (ScheduleSlot $s) => $final[$s->id] !== null)
                ->groupBy(fn (ScheduleSlot $s) => $final[$s->id].'|'.$s->outlet_shift_id)
                ->filter(fn ($group) => $group->count() > 1);
            if ($duplicates->isNotEmpty()) {
                $codes = Employee::whereKey($duplicates->keys()->map(fn ($k) => (int) explode('|', $k)[0]))->pluck('code')->implode(', ');
                throw ValidationException::withMessages(['assignments' => "Karyawan {$codes} dipilih lebih dari sekali pada shift yang sama."]);
            }

            // Satu orang hanya boleh di satu outlet per hari (shift apa pun). Double shift di outlet yang sama tetap boleh.
            $crossOutlet = $slots->filter(fn (ScheduleSlot $s) => $final[$s->id] !== null)
                ->groupBy(fn (ScheduleSlot $s) => $final[$s->id])
                ->filter(fn ($group) => $group->pluck('outlet_id')->unique()->count() > 1);
            if ($crossOutlet->isNotEmpty()) {
                $codes = Employee::query()->whereKey($crossOutlet->keys())->pluck('code', 'id');
                $details = $crossOutlet->map(fn ($group, $employeeId) => ($codes[$employeeId] ?? '?').' ('
                    .$group->map(fn (ScheduleSlot $s) => "{$s->outlet->name} {$s->outletShift->label}")->implode(' & ').')')
                    ->implode(', ');
                throw ValidationException::withMessages(['assignments' => "Satu karyawan tidak boleh ditempatkan di dua outlet berbeda pada hari yang sama: {$details}."]);
            }

            // Karyawan hanya boleh mengisi outlet lini bisnisnya sendiri.
            $people = Employee::query()->whereKey($final->filter()->unique()->values())->get(['id', 'code', 'business_line_id'])->keyBy('id');
            $otherLine = $slots->filter(fn (ScheduleSlot $s) => $final[$s->id] !== null
                && $people->get($final[$s->id])?->business_line_id !== $s->outlet->business_line_id);
            if ($otherLine->isNotEmpty()) {
                $list = $otherLine->map(fn (ScheduleSlot $s) => $people->get($final[$s->id])?->code)->unique()->implode(', ');
                throw ValidationException::withMessages(['assignments' => "Karyawan {$list} bukan anggota lini bisnis outlet tersebut."]);
            }

            $codes = $people->pluck('code', 'id');
            $changed = 0;
            foreach ($slots as $slot) {
                $newId = $final[$slot->id];
                $touched = false;
                $before = max(0, min(720, (int) ($overtime[$slot->id]['before'] ?? $slot->overtime_before_minutes)));
                $after = max(0, min(720, (int) ($overtime[$slot->id]['after'] ?? $slot->overtime_after_minutes)));
                if ($newId === null) {
                    $before = $after = 0; // slot kosong tidak punya lembur
                }

                if ($before !== $slot->overtime_before_minutes || $after !== $slot->overtime_after_minutes) {
                    $slot->update(['overtime_before_minutes' => $before, 'overtime_after_minutes' => $after, 'adjusted_by' => 'admin']);
                    if ($newId !== null) {
                        ScheduleNote::log($date, ScheduleNoteType::AdminEdit,
                            "Admin mengatur lembur {$codes[$newId]} di {$slot->outletShift->label} {$slot->outlet->name}: ".ScheduleSlot::formatCode($slot->outletShift->name, $before, $after).'.',
                            $slot->outlet_id, $newId);
                    }
                    $touched = true;
                }

                if ($newId === $slot->employee_id) {
                    $changed += (int) $touched;

                    continue;
                }

                $oldLabel = $slot->employee?->code ?? 'Kosong';
                // Kosongkan dulu agar tidak bentrok unique index saat orang dipindah antar slot.
                $slot->update(['employee_id' => null]);
                $slot->update([
                    'employee_id' => $newId,
                    'status' => $newId ? ScheduleSlotStatus::Filled : ScheduleSlotStatus::Empty,
                    'note' => 'Diedit manual oleh admin',
                    'adjusted_by' => 'admin',
                ]);
                ScheduleNote::log($date, ScheduleNoteType::AdminEdit,
                    "Admin mengubah {$slot->outletShift->label} di {$slot->outlet->name} dari {$oldLabel} menjadi ".($codes[$newId] ?? 'Kosong').'.',
                    $slot->outlet_id, $newId);
                $changed++;
            }

            return $changed;
        });
    }
}
