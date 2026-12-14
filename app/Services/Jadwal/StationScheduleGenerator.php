<?php

namespace App\Services\Jadwal;

use App\Enums\ScheduleNoteType;
use App\Enums\ScheduleSlotStatus;
use App\Models\BusinessLine;
use App\Models\Employee;
use App\Models\Outlet;
use App\Models\OutletShift;
use App\Models\ScheduleSlot;
use App\Models\ShiftRequest;
use App\Support\IndonesianCalendar;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Random\Randomizer;

/**
 * Menyusun jadwal satu bulan untuk lini berstasiun (cafe: Bar, CS & Server, Kitchen).
 *
 * Kebutuhan per tanggal, per outlet × stasiun (Sabtu-Minggu memakai angka akhir pekan):
 *  - total orang per hari (Outlet → Kebutuhan orang per hari per stasiun, mis. Bar 4, Kitchen 4, CS 2);
 *  - minimal orang per shift (Outlet → Shift → Minimal orang per stasiun, mis. OP 1 & CL 1).
 * Total yang dipakai = max(total harian, jumlah minimal). Shift tiap orang mengikuti request-nya.
 * Minimal per shift wajib: bila yang me-request sudah memenuhi total tapi OP/CL masih kosong, OP/CL tetap
 * diisi staf tanpa request (total hari itu bisa lebih dari standar).
 * Karyawan hanya dijadwalkan di stasiunnya, maksimal 1 shift per hari. Request boleh berisi beberapa
 * shift ("bisa di salah satunya").
 *
 * Urutan per tanggal:
 *  0. Request libur melebihi kuota harian lini ini ditolak (siapa cepat dia dapat, lihat LeaveQuota).
 *  B. Minimal tiap shift diisi karyawan yang me-request shift tsb. Slot dengan kandidat paling sedikit diisi
 *     dulu (sama banyak: yang tidak memaksa bentrok KRS); kandidat: tidak bentrok KRS > tim sendiri > secondary > lainnya > paling sedikit shift
 *     > paling sedikit pilihan shift hari itu.
 *  B2. Yang me-request ditambahkan sampai total harian, di shift pilihannya yang paling sepi.
 *  B3. Minimal yang masih kurang diisi karyawan stasiun itu tanpa request (lalu yang libur-nya ditolak).
 *  B4. Total harian yang masih kurang diisi karyawan tanpa request, di shift ber-minimal yang paling sepi.
 *  Jam buka (Outlet → Jam operasional untuk jadwal): tiap stasiun dijaga minimal 1 orang selama buka. Setelah B (dari
 *  yang me-request) dan B3 (dari yang tanpa request), shift penutup jam kosong ditambahkan (cover), walau melebihi total.
 *  C. Minimal yang tetap kosong dicatat sebagai slot kosong + kekurangan; total harian yang kurang
 *     dan jam buka yang tidak dijaga juga dicatat.
 * Jeda antar shift minimal MIN_REST_MINUTES (mis. CL tidak disambung OP besoknya), juga dari akhir bulan sebelumnya.
 * Bentrok KRS "wajib" (magang/bimbingan) = tidak ditempatkan di shift itu sama sekali.
 * Karyawan tanpa stasiun tidak dijadwalkan dan dicatat. Pemetaan tim tidak wajib di lini ini.
 */
class StationScheduleGenerator
{
    /** 7 jam: M2 (selesai 00:00) masih boleh disambung OP, CL / N tidak. */
    private const MIN_REST_MINUTES = 420;

    private Randomizer $randomizer;

    /** Hari ke-n bulan ini (0 = tanggal 1), untuk menghitung jeda antar shift. */
    private int $dayIndex = 0;

    /** @var array<int, int> employee_id => selesai shift terakhir, menit sejak tanggal 1 pukul 00:00 */
    private array $lastEnd = [];

    /** @var array<int, int> employee_id => jumlah shift bulan ini */
    private array $shiftCount = [];

    /** @var array<string, int> "outlet:stasiun" => orang terjadwal hari ini */
    private array $dayCount = [];

    /** @var array<string, array<int, int>> "outlet:stasiun" => outlet_shift_id => orang terjadwal hari ini */
    private array $dayShiftCount = [];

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

        $outlets = Outlet::active()->forLine($line)->ordered()->with(['shifts.stationCapacities', 'stationNeeds'])->get();
        $stations = $line->stations()->pluck('name', 'id');

        $all = Employee::active()->forLine($line)->orderBy('code')->get()->keyBy('id');
        $employees = $all->filter(fn (Employee $e) => $e->station_id !== null && $stations->has($e->station_id));
        foreach ($all->diffKeys($employees) as $e) {
            $this->note($start->toDateString(), ScheduleNoteType::Unmapped,
                "{$e->code} belum punya stasiun — tidak dijadwalkan bulan ini. Isi stasiun di data Karyawan.", null, $e->id);
        }

        $this->lastEnd = ScheduleSlot::query()->with('outletShift')
            ->whereIn('employee_id', $employees->keys())->where('date', $start->subDay()->toDateString())->get()
            ->mapWithKeys(fn (ScheduleSlot $s) => [$s->employee_id => $s->outletShift->minutes()[1] - 1440])->all();
        /** @var array<string, true> $unreachable jam buka yang tidak punya shift sama sekali (dicatat sekali per bulan) */
        $unreachable = [];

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
            $this->dayIndex = $day->day - 1;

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

            // --- Kebutuhan hari ini: minimal per shift (satu baris per orang) + total per outlet × stasiun ---
            $this->dayCount = $this->dayShiftCount = [];
            /** @var list<array{outlet: Outlet, shift: OutletShift, station: int}> $open */
            $open = [];
            /** @var array<string, array{outlet: Outlet, station: int, need: int, minShifts: list<OutletShift>, window: array{0: int, 1: int}|null}> $groups */
            $groups = [];
            foreach ($outlets as $outlet) {
                foreach ($outlet->shifts as $shift) {
                    foreach ($shift->stationCapacities as $need) {
                        if (! $stations->has($need->station_id) || $need->capacityOn($day) < 1) {
                            continue;
                        }
                        $group = &$groups[self::key($outlet->id, $need->station_id)];
                        $group ??= ['outlet' => $outlet, 'station' => $need->station_id, 'need' => 0, 'minShifts' => [], 'window' => null];
                        $group['need'] += $need->capacityOn($day);
                        $group['minShifts'][] = $shift;
                        unset($group);
                        for ($i = 0; $i < $need->capacityOn($day); $i++) {
                            $open[] = ['outlet' => $outlet, 'shift' => $shift, 'station' => $need->station_id];
                        }
                    }
                }
                foreach ($outlet->stationNeeds as $need) {
                    if (! $stations->has($need->station_id)) {
                        continue;
                    }
                    $group = &$groups[self::key($outlet->id, $need->station_id)];
                    $group ??= ['outlet' => $outlet, 'station' => $need->station_id, 'need' => 0, 'minShifts' => [], 'window' => null];
                    $group['need'] = max($group['need'], $need->needOn($day));
                    unset($group);
                }
                if ($window = $this->window($outlet, $day)) {
                    $chain = $this->plan([$window], $outlet->shifts);
                    foreach ($stations->keys() as $stationId) {
                        $group = &$groups[self::key($outlet->id, $stationId)];
                        $group ??= ['outlet' => $outlet, 'station' => $stationId, 'need' => 0, 'minShifts' => [], 'window' => null];
                        $group['window'] = $window;
                        $group['need'] = max($group['need'], count($chain));
                        $group['minShifts'] = collect([...$group['minShifts'], ...$chain])->unique('id')->all();
                        unset($group);
                    }
                }
            }

            // --- Phase B: yang me-request shift tsb ---
            $isCandidate = fn (Employee $e, array $slot) => $e->station_id === $slot['station'] && ! isset($onLeave[$e->id])
                && in_array($slot['shift']->name, $wanted[$date][$e->id] ?? [], true);
            $outletShifts = fn (Outlet $outlet, array $names) => $outlet->shifts->filter(fn (OutletShift $s) => in_array($s->name, $names, true))->all();
            $rank = fn (Employee $e, array $slot, bool $conflict) => [
                $conflict ? 1 : 0,
                TeamPriority::for($e, $slot['outlet']->id) ?? TeamPriority::OTHER_TEAM,
                $this->shiftCount[$e->id] ?? 0,
                count($wanted[$date][$e->id] ?? []),
            ];
            $open = $this->fill($open, $employees, $isCandidate, $rank, $date, $dow, $krs, assigned: $assigned, auto: false);
            $this->cover($groups, $employees, $isCandidate, $rank, $date, $dow, $krs, $assigned, auto: false);

            // --- Phase B2: yang me-request, sampai total harian, di shift pilihannya ---
            $this->extend($groups, $employees,
                fn (Employee $e, array $group) => isset($onLeave[$e->id]) ? [] : $outletShifts($group['outlet'], $wanted[$date][$e->id] ?? []),
                $rank, $date, $dow, $krs, $assigned, auto: false);

            foreach ($wanted[$date] ?? [] as $id => $shifts) {
                if (! isset($assigned[$id]) && ! isset($onLeave[$id]) && $employees->has($id)) {
                    $this->note($date, ScheduleNoteType::RequestUnfulfilled,
                        'Request shift '.implode('/', $shifts)." {$employees[$id]->code} tidak kebagian slot"
                        .(array_filter($outlets->flatMap->shifts->all(), fn (OutletShift $s) => in_array($s->name, $shifts, true) && $this->rested($id, $s)) === []
                            ? ' (jeda dari shift kemarin kurang dari '.intdiv(self::MIN_REST_MINUTES, 60).' jam).' : '.'), null, $id);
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
            $this->cover($groups, $employees, $isFree, $rankFree, $date, $dow, $krs, $assigned, auto: true, leaveRejected: $leaveRejected);

            // --- Phase B4: tanpa request, sampai total harian, di shift ber-minimal (mis. OP/CL) ---
            $this->extend($groups, $employees,
                fn (Employee $e, array $group) => $isFree($e, $group) ? $group['minShifts'] : [],
                $rankFree, $date, $dow, $krs, $assigned, auto: true, leaveRejected: $leaveRejected);

            // --- Phase C: tetap kosong ---
            foreach ($open as $slot) {
                $this->slot($slot, $date, null);
                $this->note($date, ScheduleNoteType::Shortage,
                    "Kekurangan staf {$stations[$slot['station']]} shift {$slot['shift']->name} di {$slot['outlet']->name}.", $slot['outlet']->id);
            }
            foreach ($groups as $key => $group) {
                $have = $this->dayCount[$key] ?? 0;
                $emptyMinimum = count(array_filter($open, fn (array $slot) => self::key($slot['outlet']->id, $slot['station']) === $key));
                if ($have + $emptyMinimum < $group['need']) { // slot minimal yang kosong sudah dicatat di atas
                    $this->note($date, ScheduleNoteType::Shortage,
                        "Kekurangan staf {$stations[$group['station']]} di {$group['outlet']->name}: {$have} dari {$group['need']} orang/hari.", $group['outlet']->id);
                }
                if ($group['window'] === null) {
                    continue;
                }
                $outlet = $group['outlet'];
                foreach ($this->gaps([$group['window']], $outlet->shifts) as $gap) {
                    $range = self::clock($gap);
                    if (! isset($unreachable["{$outlet->id}:{$range}"])) {
                        $unreachable["{$outlet->id}:{$range}"] = true;
                        $this->note($date, ScheduleNoteType::Shortage,
                            "Jam buka {$outlet->name} {$range} tidak punya shift sama sekali. Sesuaikan jam shift di Outlet → Shift.", $outlet->id);
                    }
                }
                $reachable = $this->gaps([$group['window']], $outlet->shifts, invert: true);
                $empty = $this->gaps($reachable, $this->placedShifts($key, $outlet));
                if ($empty !== []) {
                    $this->note($date, ScheduleNoteType::Shortage,
                        "{$stations[$group['station']]} di {$outlet->name} tidak ada yang jaga pukul ".implode(', ', array_map(self::clock(...), $empty)).'.', $outlet->id);
                }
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
                    if (isset($assigned[$e->id]) || ! $isCandidate($e, $slot)
                        || ! $this->rested($e->id, $slot['shift'])
                        || $krs->blocks($e->id, $dow, $slot['shift']->startsAt(), $slot['shift']->endsAt())) {
                        continue;
                    }
                    $conflict = $krs->conflict($e->id, $dow, $slot['shift']->startsAt(), $slot['shift']->endsAt());
                    $candidates[] = [...$rank($e, $slot, $conflict !== null), $this->randomizer->nextFloat(), $e->id, $conflict];
                }
                if ($candidates === []) {
                    continue;
                }
                sort($candidates);
                // Slot dengan kandidat paling sedikit dulu; bila sama, yang kandidat terbaiknya tidak bentrok KRS.
                $key = [count($candidates), end($candidates[0]) === null ? 0 : 1];
                if ($best === null || $key < $best[1]) {
                    $best = [$index, $key, $candidates[0]];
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
            $this->place($slot, $employees[$id], $conflict, $date, $assigned, $auto, $leaveRejected);
        }
    }

    /**
     * Tambah orang ke outlet × stasiun yang belum mencapai total harian. Tiap putaran memilih karyawan
     * dengan peringkat terbaik di semua kelompok; shift-nya = pilihan yang tidak bentrok KRS lalu paling sepi.
     *
     * @param  array<string, array{outlet: Outlet, station: int, need: int, minShifts: list<OutletShift>}>  $groups
     * @param  Collection<int, Employee>  $employees
     * @param  callable(Employee, array): array<OutletShift>  $options  shift yang boleh untuk karyawan tsb
     * @param  array<int, true>  $assigned
     * @param  array<int, true>  $leaveRejected
     */
    private function extend(array $groups, $employees, callable $options, callable $rank, string $date, int $dow, KrsConflictChecker $krs, array &$assigned, bool $auto, array $leaveRejected = []): void
    {
        while (true) {
            $best = null;
            foreach ($groups as $key => $group) {
                if (($this->dayCount[$key] ?? 0) >= $group['need']) {
                    continue;
                }
                foreach ($employees as $e) {
                    if (isset($assigned[$e->id]) || $e->station_id !== $group['station']) {
                        continue;
                    }
                    $choice = null;
                    foreach ($options($e, $group) as $shift) {
                        if (! $this->rested($e->id, $shift) || $krs->blocks($e->id, $dow, $shift->startsAt(), $shift->endsAt())) {
                            continue;
                        }
                        $conflict = $krs->conflict($e->id, $dow, $shift->startsAt(), $shift->endsAt());
                        $order = [$conflict ? 1 : 0, $this->dayShiftCount[$key][$shift->id] ?? 0, $shift->sort_order];
                        if ($choice === null || $order < $choice[0]) {
                            $choice = [$order, $shift, $conflict];
                        }
                    }
                    if ($choice === null) {
                        continue;
                    }
                    $candidate = [...$rank($e, ['outlet' => $group['outlet'], 'shift' => $choice[1], 'station' => $group['station']], $choice[2] !== null), $this->randomizer->nextFloat()];
                    if ($best === null || $candidate < $best[0]) {
                        $best = [$candidate, $e, $group, $choice[1], $choice[2]];
                    }
                }
            }
            if ($best === null) {
                return;
            }

            [, $e, $group, $shift, $conflict] = $best;
            $this->place(['outlet' => $group['outlet'], 'shift' => $shift, 'station' => $group['station']], $e, $conflict, $date, $assigned, $auto, $leaveRejected);
        }
    }

    /**
     * @param  array{outlet: Outlet, shift: OutletShift, station: int}  $slot
     * @param  array<int, true>  $assigned
     * @param  array<int, true>  $leaveRejected
     */
    private function place(array $slot, Employee $employee, ?array $conflict, string $date, array &$assigned, bool $auto, array $leaveRejected): void
    {
        $id = $employee->id;
        $where = "{$slot['shift']->name} di {$slot['outlet']->name}";

        $note = $auto && isset($leaveRejected[$id]) ? 'Libur ditolak (kuota penuh)' : null;
        if ($conflict) {
            $note = "Bentrok KRS: {$conflict['label']}";
            $this->note($date, $auto ? ScheduleNoteType::KrsConflictAuto : ScheduleNoteType::KrsConflict,
                "{$employee->code}".($auto ? ' (tanpa request)' : '')." di {$where}, BENTROK KRS {$conflict['label']}.", $slot['outlet']->id, $id);
        } elseif ($auto) {
            $this->note($date, ScheduleNoteType::AutoFilled, "{$employee->code} (tanpa request) mengisi {$where}.", $slot['outlet']->id, $id);
        }

        $this->slot($slot, $date, $id, $note);
        $assigned[$id] = true;
    }

    /**
     * Tutup jam buka yang belum dijaga di tiap outlet × stasiun: rencanakan shift penutup dari kandidat yang
     * ada, isi, lalu ulangi (shift yang tidak jadi terisi diganti shift lain) sampai tidak ada kemajuan.
     *
     * @param  array<string, array{outlet: Outlet, station: int, need: int, minShifts: list<OutletShift>, window: array{0: int, 1: int}|null}>  $groups
     * @param  Collection<int, Employee>  $employees
     * @param  array<int, true>  $assigned
     * @param  array<int, true>  $leaveRejected
     */
    private function cover(array $groups, $employees, callable $isCandidate, callable $rank, string $date, int $dow, KrsConflictChecker $krs, array &$assigned, bool $auto, array $leaveRejected = []): void
    {
        do {
            $before = count($assigned);
            $open = [];
            foreach ($groups as $key => $group) {
                if ($group['window'] === null) {
                    continue;
                }
                $slots = $group['outlet']->shifts->map(fn (OutletShift $s) => ['outlet' => $group['outlet'], 'shift' => $s, 'station' => $group['station']]);
                $available = $slots->filter(fn (array $slot) => $employees->contains(fn (Employee $e) => ! isset($assigned[$e->id])
                    && $isCandidate($e, $slot) && $this->rested($e->id, $slot['shift'])
                    && ! $krs->blocks($e->id, $dow, $slot['shift']->startsAt(), $slot['shift']->endsAt())))->pluck('shift');
                foreach ($this->plan($this->gaps([$group['window']], $this->placedShifts($key, $group['outlet'])), $available) as $shift) {
                    $open[] = ['outlet' => $group['outlet'], 'shift' => $shift, 'station' => $group['station']];
                }
            }
            $this->fill($open, $employees, $isCandidate, $rank, $date, $dow, $krs, $assigned, $auto, $leaveRejected);
        } while (count($assigned) > $before);
    }

    /**
     * Jam yang harus dijaga hari itu. Bila besoknya langsung buka lagi (24 jam), cukup sampai shift pembuka besok masuk.
     *
     * @return array{0: int, 1: int}|null
     */
    private function window(Outlet $outlet, CarbonImmutable $day): ?array
    {
        $window = $outlet->operatingHoursOn($day);
        $next = $outlet->operatingHoursOn($day->addDay());
        if ($window && $next && $window[1] === $next[0] + 1440) {
            $opening = $outlet->shifts->map(fn (OutletShift $s) => $s->minutes()[0])->filter(fn (int $start) => $start <= $next[0])->max();
            $window[1] = ($opening ?? $next[0]) + 1440;
        }

        return $window;
    }

    /**
     * Shift sesedikit mungkin untuk menutup jam kosong: dari jam kosong paling awal, ambil shift yang menjaga
     * paling lama, lalu yang paling sedikit lewat dari kebutuhan. Jam tanpa shift dilewati.
     *
     * @param  list<array{0: int, 1: int}>  $gaps
     * @param  iterable<OutletShift>  $shifts
     * @return list<OutletShift>
     */
    private function plan(array $gaps, iterable $shifts): array
    {
        $chain = [];
        $at = 0;
        foreach ($gaps as [$from, $to]) {
            $at = max($at, $from);
            while ($at < $to) {
                $best = null;
                $next = $to;
                foreach ($shifts as $shift) {
                    [$start, $end] = $shift->minutes();
                    if ($start > $at) {
                        $next = min($next, $start);
                    } elseif ($end > $at) {
                        $order = [-min($end, $to), $end, $shift->sort_order];
                        if ($best === null || $order < $best[0]) {
                            $best = [$order, $shift, $end];
                        }
                    }
                }
                if ($best !== null) {
                    $chain[] = $best[1];
                }
                $at = $best[2] ?? $next;
            }
        }

        return $chain;
    }

    /**
     * Bagian rentang yang tidak dijaga shift mana pun (invert: bagian yang dijaga).
     *
     * @param  list<array{0: int, 1: int}>  $ranges
     * @param  iterable<OutletShift>  $shifts
     * @return list<array{0: int, 1: int}>
     */
    private function gaps(array $ranges, iterable $shifts, bool $invert = false): array
    {
        $open = $ranges;
        foreach ($shifts as $shift) {
            $open = self::subtract($open, $shift->minutes());
        }
        if (! $invert) {
            return $open;
        }
        foreach ($open as $gap) {
            $ranges = self::subtract($ranges, $gap);
        }

        return $ranges;
    }

    /**
     * @param  list<array{0: int, 1: int}>  $ranges
     * @param  array{0: int, 1: int}  $cut
     * @return list<array{0: int, 1: int}>
     */
    private static function subtract(array $ranges, array $cut): array
    {
        $rest = [];
        foreach ($ranges as [$from, $to]) {
            foreach ([[$from, min($to, $cut[0])], [max($from, $cut[1]), $to]] as $part) {
                if ($part[0] < $part[1]) {
                    $rest[] = $part;
                }
            }
        }

        return $rest;
    }

    /**
     * @return Collection<int, OutletShift> shift yang sudah ada orangnya hari ini di kelompok itu
     */
    private function placedShifts(string $key, Outlet $outlet): Collection
    {
        return $outlet->shifts->filter(fn (OutletShift $s) => isset($this->dayShiftCount[$key][$s->id]));
    }

    /**
     * Jeda dari shift terakhir karyawan itu cukup?
     */
    private function rested(int $employeeId, OutletShift $shift): bool
    {
        return ! isset($this->lastEnd[$employeeId])
            || $this->dayIndex * 1440 + $shift->minutes()[0] - $this->lastEnd[$employeeId] >= self::MIN_REST_MINUTES;
    }

    /**
     * @param  array{0: int, 1: int}  $range
     */
    private static function clock(array $range): string
    {
        return implode('–', array_map(fn (int $m) => sprintf('%02d:%02d', intdiv($m, 60) % 24, $m % 60), $range));
    }

    private static function key(int $outletId, int $stationId): string
    {
        return "{$outletId}:{$stationId}";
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
            $this->lastEnd[$employeeId] = $this->dayIndex * 1440 + $slot['shift']->minutes()[1];
            $key = self::key($slot['outlet']->id, $slot['station']);
            $this->dayCount[$key] = ($this->dayCount[$key] ?? 0) + 1;
            $this->dayShiftCount[$key][$slot['shift']->id] = ($this->dayShiftCount[$key][$slot['shift']->id] ?? 0) + 1;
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
