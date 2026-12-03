<?php

namespace App\Services\Jadwal;

use App\Enums\ScheduleNoteType;
use App\Enums\ScheduleSlotStatus;
use App\Models\BusinessLine;
use App\Models\Employee;
use App\Models\Outlet;
use App\Models\OutletShift;
use App\Models\ShiftRequest;
use App\Support\IndonesianCalendar;
use Illuminate\Support\Collection;
use Random\Randomizer;

/**
 * Menyusun jadwal satu bulan untuk lini berstasiun (cafe: Bar, CS & Server, Kitchen).
 *
 * Kebutuhan per tanggal = kebutuhan tiap stasiun di tiap shift outlet (Outlet → Shift → Kebutuhan per
 * stasiun; Sabtu-Minggu memakai angka akhir pekan). Karyawan hanya mengisi slot stasiunnya.
 * Request boleh berisi beberapa shift ("bisa di salah satunya").
 *
 * Urutan per tanggal:
 *  0. Request libur melebihi kuota harian lini ini ditolak (siapa cepat dia dapat, lihat LeaveQuota).
 *  B. Slot diisi karyawan stasiun itu yang me-request shift tsb. Slot dengan kandidat paling sedikit diisi
 *     dulu; kandidat: tidak bentrok KRS > tim sendiri > secondary > lainnya > paling sedikit shift
 *     > paling sedikit pilihan shift hari itu.
 *  B3. Slot yang masih kurang diisi karyawan stasiun itu tanpa request (lalu yang libur-nya ditolak).
 *  C. Slot yang tetap kosong dicatat sebagai kekurangan staf.
 * Karyawan tanpa stasiun tidak dijadwalkan dan dicatat. Pemetaan tim tidak wajib di lini ini.
 */
class StationScheduleGenerator
{
    private Randomizer $randomizer;

    /** @var array<int, int> employee_id => jumlah shift bulan ini */
    private array $shiftCount = [];

    /** @var list<array<string, mixed>> */
    private array $slotRows = [];

    /** @var list<array<string, mixed>> */
    private array $noteRows = [];

    public function __construct(?Randomizer $randomizer = null)
    {
        $this->randomizer = $randomizer ?? new Randomizer;
    }

    /**
     * Hapus & susun ulang jadwal + catatan lini tersebut untuk bulan itu.
     *
     * @return array{slots: int, notes: int}
     */
    public function generateMonth(int $year, int $month, BusinessLine $line): array
    {
        $this->shiftCount = $this->slotRows = $this->noteRows = [];

        $start = IndonesianCalendar::monthStart($year, $month);
        $end = $start->endOfMonth()->startOfDay();

        $outlets = Outlet::active()->forLine($line)->ordered()->with('shifts.stationCapacities')->get();
        $stations = $line->stations()->pluck('name', 'id');

        $all = Employee::active()->forLine($line)->orderBy('code')->get()->keyBy('id');
        $employees = $all->filter(fn (Employee $e) => $e->station_id !== null && $stations->has($e->station_id));
        foreach ($all->diffKeys($employees) as $e) {
            $this->note($start->toDateString(), ScheduleNoteType::Unmapped,
                "{$e->code} belum punya stasiun — tidak dijadwalkan bulan ini. Isi stasiun di data Karyawan.", null, $e->id);
        }

        $krs = KrsConflictChecker::load($employees->keys()->all());
        $leaveQuota = new LeaveQuota($line);

        $requests = ShiftRequest::query()
            ->whereIn('employee_id', $employees->keys())
            ->whereBetween('date', [$start->toDateString(), $end->toDateString()])
            ->orderBy('created_at')->orderBy('id')
            ->get();

        /** @var array<string, array<int, list<string>>> $wanted date => employee_id => [shift] */
        $wanted = [];
        /** @var array<string, list<ShiftRequest>> $leaveQueue */
        $leaveQueue = [];
        foreach ($requests as $r) {
            $date = $r->date->toDateString();
            if ($r->isLeave()) {
                $leaveQueue[$date][] = $r;
            } else {
                $wanted[$date][$r->employee_id] = $r->shifts();
            }
        }

        for ($day = $start; $day->lte($end); $day = $day->addDay()) {
            $date = $day->toDateString();
            $dow = $day->dayOfWeekIso;
            $assigned = [];

            // --- Phase 0: kuota libur harian ---
            [$accepted, $rejected] = $leaveQuota->split($leaveQueue[$date] ?? []);
            $onLeave = array_fill_keys(array_map(fn (ShiftRequest $r) => $r->employee_id, $accepted), true);
            $leaveRejected = array_fill_keys(array_map(fn (array $x) => $x['request']->employee_id, $rejected), true);
            foreach ($rejected as ['request' => $r, 'quota' => $quota]) {
                $this->note($date, ScheduleNoteType::LeaveRejected, sprintf(
                    'Libur TIDAK diakomodasi (kuota libur %s %d orang/hari sudah penuh). %s diajukan %s.',
                    $line->name, $quota, $employees[$r->employee_id]->code, $r->created_at?->format('d M H:i') ?? '-',
                ), LeaveQuota::teamOf($employees[$r->employee_id]), $r->employee_id);
            }

            // --- Kebutuhan hari ini: satu baris per orang yang dibutuhkan ---
            /** @var list<array{outlet: Outlet, shift: OutletShift, station: int}> $open */
            $open = [];
            foreach ($outlets as $outlet) {
                foreach ($outlet->shifts as $shift) {
                    foreach ($shift->stationCapacities as $need) {
                        if (! $stations->has($need->station_id)) {
                            continue;
                        }
                        for ($i = 0; $i < $need->capacityOn($day); $i++) {
                            $open[] = ['outlet' => $outlet, 'shift' => $shift, 'station' => $need->station_id];
                        }
                    }
                }
            }

            // --- Phase B: yang me-request shift tsb ---
            $isCandidate = fn (Employee $e, array $slot) => $e->station_id === $slot['station'] && ! isset($onLeave[$e->id])
                && in_array($slot['shift']->name, $wanted[$date][$e->id] ?? [], true);
            $rank = fn (Employee $e, array $slot, bool $conflict) => [
                $conflict ? 1 : 0,
                TeamPriority::for($e, $slot['outlet']->id) ?? TeamPriority::OTHER_TEAM,
                $this->shiftCount[$e->id] ?? 0,
                count($wanted[$date][$e->id] ?? []),
            ];
            $open = $this->fill($open, $employees, $isCandidate, $rank, $date, $dow, $krs, assigned: $assigned, auto: false);

            foreach ($wanted[$date] ?? [] as $id => $shifts) {
                if (! isset($assigned[$id]) && ! isset($onLeave[$id]) && $employees->has($id)) {
                    $this->note($date, ScheduleNoteType::RequestUnfulfilled,
                        'Request shift '.implode('/', $shifts)." {$employees[$id]->code} tidak kebagian slot.", null, $id);
                }
            }

            // --- Phase B3: karyawan stasiun itu tanpa request (lalu yang libur-nya ditolak) ---
            $isFree = fn (Employee $e, array $slot) => $e->station_id === $slot['station'] && ! isset($onLeave[$e->id])
                && (! isset($wanted[$date][$e->id]) || isset($leaveRejected[$e->id]));
            $rankFree = fn (Employee $e, array $slot, bool $conflict) => [
                isset($leaveRejected[$e->id]) ? 1 : 0,
                $conflict ? 1 : 0,
                TeamPriority::for($e, $slot['outlet']->id) ?? TeamPriority::OTHER_TEAM,
                $this->shiftCount[$e->id] ?? 0,
            ];
            $open = $this->fill($open, $employees, $isFree, $rankFree, $date, $dow, $krs, assigned: $assigned, auto: true, leaveRejected: $leaveRejected);

            // --- Phase C: tetap kosong ---
            foreach ($open as $slot) {
                $this->slot($slot, $date, null);
                $this->note($date, ScheduleNoteType::Shortage,
                    "Kekurangan staf {$stations[$slot['station']]} shift {$slot['shift']->name} di {$slot['outlet']->name}.", $slot['outlet']->id);
            }
        }

        return ScheduleGenerator::replaceMonth($line, $start->toDateString(), $end->toDateString(), $this->slotRows, $this->noteRows);
    }

    /**
     * Isi slot satu per satu: slot dengan kandidat paling sedikit dulu, kandidat dengan peringkat terbaik.
     *
     * @param  list<array{outlet: Outlet, shift: OutletShift, station: int}>  $open
     * @param  Collection<int, Employee>  $employees
     * @param  array<int, true>  $assigned
     * @param  array<int, true>  $leaveRejected
     * @return list<array{outlet: Outlet, shift: OutletShift, station: int}> slot yang belum terisi
     */
    private function fill(array $open, $employees, callable $isCandidate, callable $rank, string $date, int $dow, KrsConflictChecker $krs, array &$assigned, bool $auto, array $leaveRejected = []): array
    {
        while (true) {
            $best = null;
            foreach ($open as $index => $slot) {
                $candidates = [];
                foreach ($employees as $e) {
                    if (isset($assigned[$e->id]) || ! $isCandidate($e, $slot)) {
                        continue;
                    }
                    $conflict = $krs->conflict($e->id, $dow, $slot['shift']->startsAt(), $slot['shift']->endsAt());
                    $candidates[] = [...$rank($e, $slot, $conflict !== null), $this->randomizer->nextFloat(), $e->id, $conflict];
                }
                if ($candidates !== [] && ($best === null || count($candidates) < $best[1])) {
                    sort($candidates);
                    $best = [$index, count($candidates), $candidates[0]];
                }
            }
            if ($best === null) {
                return array_values($open);
            }

            [$index, , $pick] = $best;
            $slot = $open[$index];
            unset($open[$index]);
            $conflict = array_pop($pick);
            $id = array_pop($pick);
            $code = $employees[$id]->code;
            $where = "{$slot['shift']->name} di {$slot['outlet']->name}";

            $note = $auto && isset($leaveRejected[$id]) ? 'Libur ditolak (kuota penuh)' : null;
            if ($conflict) {
                $note = "Bentrok KRS: {$conflict['label']}";
                $this->note($date, $auto ? ScheduleNoteType::KrsConflictAuto : ScheduleNoteType::KrsConflict,
                    "{$code}".($auto ? ' (tanpa request)' : '')." di {$where}, BENTROK KRS {$conflict['label']}.", $slot['outlet']->id, $id);
            } elseif ($auto) {
                $this->note($date, ScheduleNoteType::AutoFilled, "{$code} (tanpa request) mengisi {$where}.", $slot['outlet']->id, $id);
            }

            $this->slot($slot, $date, $id, $note);
            $assigned[$id] = true;
        }
    }

    /**
     * @param  array{outlet: Outlet, shift: OutletShift, station: int}  $slot
     */
    private function slot(array $slot, string $date, ?int $employeeId, ?string $note = null): void
    {
        $now = now();
        $this->slotRows[] = [
            'outlet_id' => $slot['outlet']->id,
            'outlet_shift_id' => $slot['shift']->id,
            'station_id' => $slot['station'],
            'date' => $date,
            'employee_id' => $employeeId,
            'status' => ($employeeId ? ScheduleSlotStatus::Filled : ScheduleSlotStatus::Empty)->value,
            'note' => $note,
            'adjusted_by' => null,
            'created_at' => $now,
            'updated_at' => $now,
        ];

        if ($employeeId) {
            $this->shiftCount[$employeeId] = ($this->shiftCount[$employeeId] ?? 0) + 1;
        }
    }

    private function note(string $date, ScheduleNoteType $type, string $message, ?int $outletId = null, ?int $employeeId = null): void
    {
        $this->noteRows[] = [
            'date' => $date,
            'type' => $type->value,
            'message' => mb_substr($message, 0, 255),
            'outlet_id' => $outletId,
            'employee_id' => $employeeId,
            'created_at' => now(),
        ];
    }
}
