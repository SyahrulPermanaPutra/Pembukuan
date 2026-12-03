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
 * diutamakan yang me-request shift tsb → tim sendiri → secondary → tim lain →
 * paling sedikit dapat shift bulan ini.
 * Hanya karyawan lini bisnis outlet itu; slot berstasiun hanya diisi karyawan stasiun yang sama
 * (di lini berstasiun pemetaan tim tidak wajib).
 */
class SubstituteFinder
{
    /**
     * @param  list<int>  $excludeIds
     * @return Collection<int, Employee> kandidat terurut (terbaik di depan)
     */
    public function candidates(OutletShift $shift, string $date, array $excludeIds = [], ?int $stationId = null): Collection
    {
        $day = Carbon::parse($date);
        $monthRange = [$day->copy()->startOfMonth()->toDateString(), $day->copy()->endOfMonth()->toDateString()];
        $stationMode = $stationId !== null;

        $employees = Employee::query()
            ->active()
            ->forLine($shift->outlet->business_line_id)
            ->when($stationMode, fn ($q) => $q->where('station_id', $stationId))
            ->where('is_fulltime', false)
            ->whereKeyNot($excludeIds)
            ->whereDoesntHave('scheduleSlots', fn ($q) => $q->where('date', $date))
            ->whereDoesntHave('shiftRequests', fn ($q) => $q->where('date', $date)->where('shift', ShiftRequest::LEAVE))
            ->withCount(['scheduleSlots as month_shifts' => fn ($q) => $q->whereBetween('date', $monthRange)])
            ->get();

        $requested = ShiftRequest::query()->where('date', $date)->whereIn('employee_id', $employees->modelKeys())->get()
            ->filter(fn (ShiftRequest $r) => $r->includes($shift->name))->pluck('employee_id')->flip();
        $krs = KrsConflictChecker::load($employees->modelKeys());
        $priority = fn (Employee $e) => TeamPriority::for($e, $shift->outlet_id) ?? ($stationMode ? TeamPriority::OTHER_TEAM : null);

        return $employees
            ->filter(fn (Employee $e) => $priority($e) !== null
                && ! $krs->conflict($e->id, $day->dayOfWeekIso, $shift->startsAt(), $shift->endsAt()))
            ->sortBy(fn (Employee $e) => sprintf('%d|%d|%05d|%s',
                $requested->has($e->id) ? 0 : 1,
                $priority($e),
                $e->month_shifts,
                $e->code))
            ->values();
    }

    public function best(OutletShift $shift, string $date, array $excludeIds = [], ?int $stationId = null): ?Employee
    {
        return $this->candidates($shift, $date, $excludeIds, $stationId)->first();
    }

    /**
     * Apakah karyawan masih boleh mengisi slot ini (dipakai saat admin memilih pengganti manual).
     */
    public function isFree(Employee $employee, string $date): bool
    {
        return ! ScheduleSlot::query()->where('date', $date)->where('employee_id', $employee->id)->exists();
    }
}
