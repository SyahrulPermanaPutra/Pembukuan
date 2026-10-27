<?php

namespace App\Services\Jadwal;

use App\Models\Employee;
use App\Models\OutletShift;
use App\Models\ScheduleSlot;
use App\Models\ShiftRequest;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Mencari pengganti untuk satu slot dengan aturan yang sama seperti ScheduleGenerator:
 * hanya parttime yang free hari itu, tidak minta libur, tidak bentrok KRS, sudah dipetakan,
 * diutamakan yang me-request shift tsb → tim sendiri → secondary → backup → tim lain →
 * paling sedikit dapat shift bulan ini.
 */
class SubstituteFinder
{
    /**
     * @param  list<int>  $excludeIds
     * @return Collection<int, Employee> kandidat terurut (terbaik di depan)
     */
    public function candidates(OutletShift $shift, string $date, array $excludeIds = []): Collection
    {
        $day = Carbon::parse($date);
        $monthRange = [$day->copy()->startOfMonth()->toDateString(), $day->copy()->endOfMonth()->toDateString()];

        $employees = Employee::query()
            ->active()
            ->where('is_fulltime', false)
            ->whereKeyNot($excludeIds)
            ->whereDoesntHave('scheduleSlots', fn ($q) => $q->where('date', $date))
            ->whereDoesntHave('shiftRequests', fn ($q) => $q->where('date', $date)->where('shift', ShiftRequest::LEAVE))
            ->withCount(['scheduleSlots as month_shifts' => fn ($q) => $q->whereBetween('date', $monthRange)])
            ->get();

        $requested = ShiftRequest::query()->where('date', $date)->where('shift', $shift->name)->pluck('employee_id')->flip();
        $krs = KrsConflictChecker::load($employees->modelKeys());

        return $employees
            ->filter(fn (Employee $e) => TeamPriority::for($e, $shift->outlet_id) !== null
                && ! $krs->conflict($e->id, $day->dayOfWeekIso, $shift->startsAt(), $shift->endsAt()))
            ->sortBy(fn (Employee $e) => sprintf('%d|%d|%05d|%s',
                $requested->has($e->id) ? 0 : 1,
                TeamPriority::for($e, $shift->outlet_id),
                $e->month_shifts,
                $e->code))
            ->values();
    }

    public function best(OutletShift $shift, string $date, array $excludeIds = []): ?Employee
    {
        return $this->candidates($shift, $date, $excludeIds)->first();
    }

    /**
     * Apakah karyawan masih boleh mengisi slot ini (dipakai saat admin memilih pengganti manual).
     */
    public function isFree(Employee $employee, string $date): bool
    {
        return ! ScheduleSlot::query()->where('date', $date)->where('employee_id', $employee->id)->exists();
    }
}
