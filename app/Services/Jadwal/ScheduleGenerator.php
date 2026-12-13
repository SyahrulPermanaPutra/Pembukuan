<?php

namespace App\Services\Jadwal;

use App\Enums\ScheduleNoteType;
use App\Enums\ScheduleSlotStatus;
use App\Enums\ShiftFillMode;
use App\Models\BusinessLine;
use App\Models\Employee;
use App\Models\Outlet;
use App\Models\ScheduleNote;
use App\Models\ScheduleSlot;
use App\Models\ShiftRequest;
use App\Support\IndonesianCalendar;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Random\Randomizer;

/**
 * Menyusun jadwal satu bulan penuh (port dari generate_schedule_for_month di jadwal-app).
 *
 * Urutan per tanggal:
 *  0. Request libur melebihi kuota harian total semua outlet ditolak (siapa cepat dia dapat, lihat LeaveQuota).
 *  A. Karyawan fulltime mengisi shift "request" di outlet tetapnya (kecuali libur / minta shift tertentu).
 *  B. Slot sisa diisi karyawan parttime yang me-request shift itu, prioritas:
 *     tidak bentrok KRS > tim sendiri > secondary > tim lain > paling sedikit shift.
 *     Bentrok KRS "wajib" (magang/bimbingan) = tidak ditempatkan sama sekali (B, B3, D).
 *  B3. Slot yang masih kurang diisi parttime tanpa request (lalu yang libur-nya ditolak).
 *  C. Slot yang tetap kosong dicatat sebagai kekurangan staf.
 *  D. Shift "auto_flex" (mis. middle) diisi dari karyawan yang masih free.
 *  E. Karyawan parttime yang belum dipetakan ke tim dicatat (tidak dijadwalkan).
 *
 * Berjalan per lini bisnis: hanya outlet & karyawan lini itu, dan hanya jadwal lini itu yang ditimpa.
 * Lini berstasiun (cafe) disusun oleh StationScheduleGenerator.
 */
class ScheduleGenerator
{
    private Randomizer $randomizer;

    /** @var array<int, int> employee_id => jumlah shift bulan ini (pemerataan beban) */
    private array $shiftCount = [];

    /** @var array<int, array<string, int>> outlet_id => nama shift => outlet_shift_id */
    private array $shiftIds = [];

    /** @var list<array<string, mixed>> */
    private array $slotRows = [];

    /** @var list<array<string, mixed>> */
    private array $noteRows = [];

    public function __construct(?Randomizer $randomizer = null)
    {
        $this->randomizer = $randomizer ?? new Randomizer;
    }

    /**
     * Hapus & susun ulang jadwal + catatan untuk bulan tersebut.
     *
     * @return array{slots: int, notes: int}
     */
    public function generateMonth(int $year, int $month, BusinessLine|int|null $line = null): array
    {
        $line = BusinessLine::resolve($line);
        if ($line->usesStations()) {
            return app(StationScheduleGenerator::class)->generateMonth($year, $month, $line);
        }

        $this->shiftCount = $this->slotRows = $this->noteRows = [];

        $start = IndonesianCalendar::monthStart($year, $month);
        $end = $start->endOfMonth()->startOfDay();

        $outlets = Outlet::active()->forLine($line)->ordered()->with('shifts')->get();
        $outletById = $outlets->keyBy('id');
        $shiftTimes = $this->shiftTimes($outlets);
        $this->shiftIds = $outlets->mapWithKeys(fn (Outlet $o) => [$o->id => $o->shifts->pluck('id', 'name')->all()])->all();

        $employees = Employee::active()->forLine($line)->get()->keyBy('id');
        $parttimeIds = $employees->where('is_fulltime', false)->keys()->all();
        $isParttime = array_fill_keys($parttimeIds, true);
        $fulltimeByOutlet = $employees->where('is_fulltime', true)->whereNotNull('outlet_id')->groupBy('outlet_id');

        $krs = KrsConflictChecker::load($employees->keys()->all());
        $leaveQuota = new LeaveQuota($line);

        $requests = ShiftRequest::query()
            ->whereIn('employee_id', $employees->keys())
            ->whereBetween('date', [$start->toDateString(), $end->toDateString()])
            ->orderBy('created_at')->orderBy('id')
            ->get();

        /** @var array<int, array<string, string>> $requestOf employee_id => date => shift */
        $requestOf = [];
        /** @var array<string, array<string, list<int>>> $requestersOf date => shift => [employee_id] */
        $requestersOf = [];
        /** @var array<string, list<ShiftRequest>> $leaveQueue */
        $leaveQueue = [];

        foreach ($requests as $r) {
            $date = $r->date->toDateString();
            $requestOf[$r->employee_id][$date] = $r->shift;
            if ($r->isLeave()) {
                $leaveQueue[$date][] = $r;
            } elseif (isset($isParttime[$r->employee_id])) {
                $requestersOf[$date][$r->shift][] = $r->employee_id;
            }
        }

        /** @var array<string, list<int>> $unmappedDays employee_id => [hari tidak terjadwal] */
        $unmappedDays = [];

        for ($day = $start; $day->lte($end); $day = $day->addDay()) {
            $date = $day->toDateString();
            $dow = $day->dayOfWeekIso;
            $assigned = [];

            // --- Phase 0: kuota libur harian ---
            [$accepted, $rejected] = $leaveQuota->split($leaveQueue[$date] ?? []);
            $onLeave = array_fill_keys(array_map(fn (ShiftRequest $r) => $r->employee_id, $accepted), true);
            $leaveRejected = array_fill_keys(array_map(fn (array $x) => $x['request']->employee_id, $rejected), true);

            foreach ($rejected as ['request' => $r, 'quota' => $quota]) {
                $team = LeaveQuota::teamOf($employees[$r->employee_id]);
                $this->note($date, ScheduleNoteType::LeaveRejected, sprintf(
                    'Libur TIDAK diakomodasi (kuota libur semua outlet %d orang/hari sudah penuh). %s diajukan %s.',
                    $quota, $employees[$r->employee_id]->code, $r->created_at?->format('d M H:i') ?? '-',
                ), $team, $r->employee_id);
            }

            // --- Phase A: fulltime mengisi outlet tetapnya ---
            /** @var array<int, array<string, int>> $fulltimeFilled outlet_id => shift => jumlah */
            $fulltimeFilled = [];
            foreach ($outlets as $outlet) {
                foreach ($fulltimeByOutlet[$outlet->id] ?? [] as $ft) {
                    $wanted = $requestOf[$ft->id][$date] ?? null;
                    if ($wanted === ShiftRequest::LEAVE) {
                        if (isset($onLeave[$ft->id])) {
                            $this->note($date, ScheduleNoteType::FulltimeLeave, "Fulltime {$ft->code} libur di {$date}. Slot di {$outlet->name} dibuka untuk digantikan.", $outlet->id, $ft->id);

                            continue;
                        }
                        $wanted = null; // libur ditolak kuota: tetap masuk penuh
                    }

                    foreach ($outlet->shifts as $shift) {
                        if ($shift->fill_mode !== ShiftFillMode::Request || ($wanted && $wanted !== $shift->name)) {
                            continue;
                        }
                        $this->slot($outlet->id, $date, $shift->name, $ft->id);
                        $assigned[$ft->id] = true;
                        $fulltimeFilled[$outlet->id][$shift->name] = ($fulltimeFilled[$outlet->id][$shift->name] ?? 0) + 1;
                    }
                }
            }

            // --- Kumpulkan slot terbuka per shift ---
            /** @var array<string, list<int>> $openSlots shift => [outlet_id per slot] */
            $openSlots = [];
            foreach ($outlets as $outlet) {
                foreach ($outlet->shifts as $shift) {
                    if ($shift->fill_mode !== ShiftFillMode::Request) {
                        continue;
                    }
                    $needed = $shift->capacity - ($fulltimeFilled[$outlet->id][$shift->name] ?? 0);
                    for ($i = 0; $i < $needed; $i++) {
                        $openSlots[$shift->name][] = $outlet->id;
                    }
                }
            }

            // --- Phase B: parttime yang me-request shift tsb ---
            /** @var array<string, list<int>> $shortage */
            $shortage = [];
            foreach ($openSlots as $shiftName => $slots) {
                [$from, $to] = $shiftTimes[$shiftName];
                $candidates = array_values(array_filter(
                    $requestersOf[$date][$shiftName] ?? [],
                    fn (int $id) => ! isset($assigned[$id]) && ! isset($onLeave[$id]),
                ));

                $pairs = [];
                foreach ($slots as $slotIndex => $outletId) {
                    foreach ($candidates as $id) {
                        $priority = TeamPriority::for($employees[$id], $outletId);
                        if ($priority === null || $krs->blocks($id, $dow, $from, $to)) {
                            continue;
                        }
                        $conflict = $krs->conflict($id, $dow, $from, $to) ? 1 : 0;
                        $pairs[] = [$conflict, $priority, $this->shiftCount[$id] ?? 0, $this->randomizer->nextFloat(), $slotIndex, $id, $outletId];
                    }
                }
                sort($pairs);

                $usedSlots = $usedCandidates = [];
                foreach ($pairs as [$conflict, , , , $slotIndex, $id, $outletId]) {
                    if (isset($usedSlots[$slotIndex]) || isset($usedCandidates[$id])) {
                        continue;
                    }
                    $usedSlots[$slotIndex] = $usedCandidates[$id] = true;
                    $note = null;
                    if ($conflict) {
                        $k = $krs->conflict($id, $dow, $from, $to);
                        $note = "Bentrok KRS: {$k['label']}";
                        $this->note($date, ScheduleNoteType::KrsConflict, "{$employees[$id]->code} di shift {$shiftName} {$outletById[$outletId]->name}, BENTROK KRS {$k['label']}.", $outletId, $id);
                    }
                    $this->slot($outletId, $date, $shiftName, $id, $note);
                    $assigned[$id] = true;
                }

                foreach ($slots as $slotIndex => $outletId) {
                    if (! isset($usedSlots[$slotIndex])) {
                        $shortage[$shiftName][] = $outletId;
                    }
                }
                foreach ($candidates as $id) {
                    if (! isset($usedCandidates[$id])) {
                        $this->note($date, ScheduleNoteType::RequestUnfulfilled, "Request shift {$shiftName} {$employees[$id]->code} tidak kebagian slot.", null, $id);
                    }
                }
            }

            // --- Phase B3: isi kekurangan dari parttime tanpa request (lalu yang libur-nya ditolak) ---
            $pool = array_values(array_filter($parttimeIds, fn (int $id) => ! isset($assigned[$id])
                && ! isset($onLeave[$id])
                && (! isset($requestOf[$id][$date]) || isset($leaveRejected[$id]))));

            foreach ($shortage as $shiftName => $outletIds) {
                [$from, $to] = $shiftTimes[$shiftName];
                $remaining = [];

                foreach ($outletIds as $outletId) {
                    $candidates = [];
                    foreach ($pool as $id) {
                        $priority = TeamPriority::for($employees[$id], $outletId);
                        if ($priority === null || $krs->blocks($id, $dow, $from, $to)) {
                            continue;
                        }
                        $conflict = $krs->conflict($id, $dow, $from, $to) ? 1 : 0;
                        $candidates[] = [isset($leaveRejected[$id]) ? 1 : 0, $conflict, $priority, $this->shiftCount[$id] ?? 0, $this->randomizer->nextFloat(), $id];
                    }
                    if ($candidates === []) {
                        $remaining[] = $outletId;

                        continue;
                    }
                    sort($candidates);
                    [$wasOnRejectedLeave, $conflict, $priority, , , $id] = $candidates[0];
                    $pool = array_values(array_diff($pool, [$id]));

                    $code = $employees[$id]->code;
                    $outletName = $outletById[$outletId]->name;
                    $note = $wasOnRejectedLeave ? 'Libur ditolak (kuota penuh)' : null;

                    if ($conflict) {
                        $k = $krs->conflict($id, $dow, $from, $to);
                        $note = "Bentrok KRS: {$k['label']}";
                        $this->note($date, ScheduleNoteType::KrsConflictAuto, "{$code} (tanpa request) di {$shiftName} di {$outletName}, BENTROK KRS {$k['label']}.", $outletId, $id);
                    } else {
                        [$type, $message] = match ($priority) {
                            TeamPriority::OWN_TEAM => [ScheduleNoteType::AutoFilled, "{$code} (anggota {$outletName}) mengisi {$shiftName}."],
                            TeamPriority::SECONDARY => [ScheduleNoteType::BorrowedSecondary, "{$code} (secondary outlet {$outletName}) mengisi {$shiftName}."],
                            default => [ScheduleNoteType::BorrowedOtherTeam, "{$code} (dipinjam dari tim lain) mengisi {$shiftName} di {$outletName}."],
                        };
                        $this->note($date, $type, $message, $outletId, $id);
                    }

                    $this->slot($outletId, $date, $shiftName, $id, $note);
                    $assigned[$id] = true;
                }

                // --- Phase C: tetap kosong ---
                foreach ($remaining as $outletId) {
                    $this->slot($outletId, $date, $shiftName, null);
                    $this->note($date, ScheduleNoteType::Shortage, "Kekurangan staf shift {$shiftName} di {$outletById[$outletId]->name}.", $outletId);
                }
            }

            // --- Phase D: shift auto_flex (mis. Middle) dari karyawan yang masih free ---
            foreach ($outlets as $outlet) {
                foreach ($outlet->shifts as $shift) {
                    if ($shift->fill_mode !== ShiftFillMode::AutoFlex) {
                        continue;
                    }
                    [$from, $to] = [$shift->startsAt(), $shift->endsAt()];
                    $free = [];
                    foreach ($parttimeIds as $id) {
                        if (isset($assigned[$id]) || isset($onLeave[$id]) || $krs->blocks($id, $dow, $from, $to)) {
                            continue;
                        }
                        $conflict = $krs->conflict($id, $dow, $from, $to) ? 1 : 0;
                        $free[] = [$conflict, TeamPriority::for($employees[$id], $outlet->id) ?? 99, $this->shiftCount[$id] ?? 0, $this->randomizer->nextFloat(), $id];
                    }
                    sort($free);

                    $picked = array_slice($free, 0, $shift->capacity);
                    foreach ($picked as $row) {
                        $id = $row[4];
                        $conflict = $row[0] ? $krs->conflict($id, $dow, $from, $to) : null;
                        $this->slot($outlet->id, $date, $shift->name, $id, $conflict ? "Bentrok KRS: {$conflict['label']}" : null);
                        $assigned[$id] = true;
                    }
                    for ($i = count($picked); $i < $shift->capacity; $i++) {
                        $this->slot($outlet->id, $date, $shift->name, null);
                        $this->note($date, ScheduleNoteType::Shortage, "Kekurangan staf {$shift->name} di {$outlet->name}.", $outlet->id);
                    }
                }
            }

            // --- Phase E: kumpulkan parttime yang belum dipetakan ---
            foreach ($parttimeIds as $id) {
                if (! isset($assigned[$id]) && ! isset($onLeave[$id]) && ! $employees[$id]->isMapped()) {
                    $unmappedDays[$id][] = $day->day;
                }
            }
        }

        foreach ($unmappedDays as $id => $days) {
            $this->note($start->toDateString(), ScheduleNoteType::Unmapped, sprintf(
                '%s belum masuk pemetaan tim — tidak dijadwalkan tgl %s. Tambahkan lewat menu Pemetaan Tim.',
                $employees[$id]->code, IndonesianCalendar::compressDays($days),
            ), null, $id);
        }

        return self::replaceMonth($line, $start->toDateString(), $end->toDateString(), $this->slotRows, $this->noteRows);
    }

    /**
     * Hapus jadwal + catatan lini itu di rentang tanggal, lalu simpan hasil generate baru (satu transaksi).
     *
     * @param  list<array<string, mixed>>  $slotRows
     * @param  list<array<string, mixed>>  $noteRows
     * @return array{slots: int, notes: int}
     */
    public static function replaceMonth(BusinessLine $line, string $from, string $to, array $slotRows, array $noteRows): array
    {
        DB::transaction(function () use ($line, $from, $to, $slotRows, $noteRows) {
            $range = [$from, $to];
            ScheduleSlot::query()->whereBetween('date', $range)
                ->whereIn('outlet_id', Outlet::query()->select('id')->where('business_line_id', $line->id))->delete();
            ScheduleNote::query()->whereBetween('date', $range)->forLine($line)->delete();

            foreach (array_chunk($slotRows, 500) as $chunk) {
                ScheduleSlot::query()->insert($chunk);
            }
            foreach (array_chunk($noteRows, 500) as $chunk) {
                ScheduleNote::query()->insert($chunk);
            }
        });

        return ['slots' => count($slotRows), 'notes' => count($noteRows)];
    }

    /**
     * Jam standar per nama shift (diambil dari konfigurasi outlet pertama yang memilikinya).
     *
     * @param  Collection<int, Outlet>  $outlets
     * @return array<string, array{0: string, 1: string}>
     */
    private function shiftTimes(Collection $outlets): array
    {
        $times = [];
        foreach ($outlets as $outlet) {
            foreach ($outlet->shifts as $shift) {
                $times[$shift->name] ??= [$shift->startsAt(), $shift->endsAt()];
            }
        }

        return $times;
    }

    private function slot(int $outletId, string $date, string $shift, ?int $employeeId, ?string $note = null): void
    {
        $now = now();
        $this->slotRows[] = [
            'outlet_id' => $outletId,
            'outlet_shift_id' => $this->shiftIds[$outletId][$shift],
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
