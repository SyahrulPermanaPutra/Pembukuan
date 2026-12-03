<?php

namespace App\Services\Jadwal;

use App\Enums\ScheduleNoteType;
use App\Enums\ScheduleSlotStatus;
use App\Enums\VisibilityMode;
use App\Models\Attendance;
use App\Models\AuditLog;
use App\Models\BookkeepingEntryEmployee;
use App\Models\Employee;
use App\Models\Outlet;
use App\Models\ScheduleNote;
use App\Models\ScheduleSlot;
use App\Models\ScheduleVisibility;
use App\Support\IndonesianCalendar;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Edit manual jadwal satu tanggal oleh admin (port dari admin_schedule_edit).
 */
class ScheduleEditor
{
    /**
     * Pastikan jumlah baris slot sesuai kapasitas terbaru tiap shift outlet
     * (mis. kapasitas dinaikkan setelah generate). Hanya untuk tanggal yang sudah digenerate.
     */
    public function ensureSlots(string $date): int
    {
        if (! ScheduleSlot::query()->where('date', $date)->exists()) {
            return 0;
        }

        $existing = ScheduleSlot::query()->where('date', $date)
            ->selectRaw('outlet_shift_id, COUNT(*) as n')->groupBy('outlet_shift_id')
            ->pluck('n', 'outlet_shift_id');

        $created = 0;
        foreach (Outlet::active()->with('shifts')->get() as $outlet) {
            foreach ($outlet->shifts as $shift) {
                $missing = $shift->capacity - (int) ($existing[$shift->id] ?? 0);
                for ($i = 0; $i < $missing; $i++) {
                    ScheduleSlot::create(['outlet_id' => $outlet->id, 'outlet_shift_id' => $shift->id, 'date' => $date, 'status' => ScheduleSlotStatus::Empty]);
                    $created++;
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
    public function clearMonth(int $year, int $month): int
    {
        $start = IndonesianCalendar::monthStart($year, $month);
        $range = [$start->toDateString(), $start->endOfMonth()->toDateString()];

        return DB::transaction(function () use ($year, $month, $range) {
            $slots = ScheduleSlot::query()->whereBetween('date', $range);
            $slotIds = (clone $slots)->select('id');
            if (Attendance::query()->whereIn('schedule_slot_id', $slotIds)->exists()
                || BookkeepingEntryEmployee::query()->whereIn('schedule_slot_id', $slotIds)->exists()) {
                throw ValidationException::withMessages(['month' => 'Jadwal bulan ini sudah dipakai untuk absen / rekap, jadi tidak bisa dihapus. Ubah per tanggal lewat Edit Jadwal.']);
            }

            $deleted = $slots->delete();
            ScheduleNote::query()->whereBetween('date', $range)->delete();
            ScheduleVisibility::updateOrCreate(
                ['year' => $year, 'month' => $month],
                ['mode' => VisibilityMode::Hidden, 'date_from' => null, 'date_to' => null],
            );
            AuditLog::record('schedule_cleared', sprintf('%04d-%02d', $year, $month), "{$deleted} slot dihapus");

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
     * @return int jumlah slot yang berubah
     *
     * @throws ValidationException bila satu orang ditaruh dua kali di shift yang sama, atau di dua outlet berbeda di hari yang sama
     */
    public function apply(string $date, array $assignments): int
    {
        return DB::transaction(function () use ($date, $assignments) {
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

            $codes = Employee::query()->whereKey($final->filter()->unique()->values())->pluck('code', 'id');
            $changed = 0;
            foreach ($slots as $slot) {
                $newId = $final[$slot->id];
                if ($newId === $slot->employee_id) {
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
