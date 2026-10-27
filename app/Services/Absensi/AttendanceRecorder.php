<?php

namespace App\Services\Absensi;

use App\Enums\AttendanceType;
use App\Models\Attendance;
use App\Models\Employee;
use App\Models\Outlet;
use App\Models\OutletShift;
use App\Models\ScheduleSlot;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

/**
 * Absen masuk & pulang dari HP karyawan, per shift outlet.
 *
 * - Masuk dibuka `check_in_opens_before_minutes` sebelum shift mulai sampai shift selesai;
 *   pulang dibuka sejak shift mulai (setelah absen masuk) sampai `check_out_grace_minutes` sesudahnya.
 * - Tanggal kerja = tanggal shift dimulai (shift lewat tengah malam tetap di tanggal mulainya).
 * - Masuk lewat dari jam mulai + toleransi → late_minutes; pulang sebelum jam selesai − toleransi → early_minutes.
 * - Ditandai untuk ditinjau admin bila: tidak terjadwal di shift itu, outlet belum punya koordinat,
 *   di luar radius outlet, lokasi HP tidak tersedia, akurasi GPS rendah, atau durasi kerja di bawah
 *   `min_work_minutes`. Absen tetap tersimpan.
 * - 1 absen masuk & 1 absen pulang per (karyawan, tanggal kerja, shift outlet).
 * - Tidak bisa absen masuk shift lain selama masih ada absen masuk yang belum absen pulang
 *   (dan jendela pulangnya belum tutup), mis. masih tercatat di outlet lain.
 */
class AttendanceRecorder
{
    public function __construct(private Geofence $geofence) {}

    /**
     * Shift jadwal karyawan hari ini (dan shift semalam yang belum lewat batas pulang), plus shift
     * tanpa jadwal yang sudah ia absen masuk. Shift yang belum dibuka tetap tampil (tombol nonaktif).
     *
     * @return list<array{shift: OutletShift, outlet: Outlet, date: string, slot: ?ScheduleSlot, starts_at: CarbonImmutable, ends_at: CarbonImmutable, check_in: ?Attendance, check_out: ?Attendance, can_check_in: bool, can_check_out: bool}>
     */
    public function openShifts(Employee $employee, ?CarbonInterface $now = null): array
    {
        $now = CarbonImmutable::instance($now ?? now());
        $dates = [$now->subDay()->toDateString(), $now->toDateString()];

        $records = Attendance::query()->where('employee_id', $employee->id)->whereIn('work_date', $dates)->get();
        $slots = ScheduleSlot::query()->with('outletShift.outlet')
            ->where('employee_id', $employee->id)->whereIn('date', $dates)->get();

        $candidates = $slots->map(fn (ScheduleSlot $s) => [$s->outletShift, $s->date->toDateString(), $s]);
        $unscheduled = $records->whereNull('schedule_slot_id')->unique(fn (Attendance $a) => $a->outlet_shift_id.'|'.$a->work_date->toDateString());
        foreach ($unscheduled as $record) {
            $candidates->push([$record->outletShift()->with('outlet')->first(), $record->work_date->toDateString(), null]);
        }

        $grace = (int) config('absensi.check_out_grace_minutes');
        $active = $this->activeCheckIn($employee, $now);

        return $candidates
            ->map(fn (array $c) => $this->describe($c[0], $c[1], $c[2], $records, $now))
            ->map(fn (array $o) => $active && ! $this->isSameShift($active, $o['shift'], $o['date']) ? ['can_check_in' => false] + $o : $o)
            ->filter(fn (array $o) => $now->lte($o['ends_at']->addMinutes($grace)))
            ->sortBy(fn (array $o) => $o['starts_at']->getTimestamp())
            ->values()
            ->all();
    }

    /**
     * Shift di outlet tertentu yang bisa diabsen masuk TANPA jadwal (mis. menggantikan teman).
     *
     * @return list<array{shift: OutletShift, date: string, starts_at: CarbonImmutable, ends_at: CarbonImmutable}>
     */
    public function unscheduledShifts(Employee $employee, Outlet $outlet, ?CarbonInterface $now = null): array
    {
        $now = CarbonImmutable::instance($now ?? now());
        if ($this->activeCheckIn($employee, $now)) {
            return [];
        }
        $taken = collect($this->openShifts($employee, $now))->map(fn (array $o) => $o['shift']->id.'|'.$o['date']);
        $done = Attendance::query()->where('employee_id', $employee->id)->where('type', AttendanceType::CheckIn)
            ->whereIn('work_date', [$now->subDay()->toDateString(), $now->toDateString()])
            ->get()->map(fn (Attendance $a) => $a->outlet_shift_id.'|'.$a->work_date->toDateString());

        $list = [];
        foreach ($outlet->shifts()->get() as $shift) {
            foreach ([$now->subDay(), $now] as $day) {
                $key = $shift->id.'|'.$day->toDateString();
                [$start, $end] = $shift->windowOn($day);
                if ($this->checkInOpen($start, $end, $now) && ! $taken->contains($key) && ! $done->contains($key)) {
                    $list[] = ['shift' => $shift, 'date' => $day->toDateString(), 'starts_at' => $start, 'ends_at' => $end];
                }
            }
        }

        return $list;
    }

    /**
     * @param  array{latitude: ?float, longitude: ?float, accuracy: ?float}|null  $location
     *
     * @throws ValidationException
     */
    public function record(Employee $employee, AttendanceType $type, OutletShift $shift, string $date, ?array $location, ?string $ip = null, ?string $userAgent = null, ?CarbonInterface $now = null): Attendance
    {
        $now = CarbonImmutable::instance($now ?? now());
        $outlet = $shift->outlet;
        $fail = fn (string $message) => throw ValidationException::withMessages(['attendance' => $message]);

        if (! $outlet?->is_active) {
            $fail('Outlet ini tidak aktif.');
        }
        if (! in_array($date, [$now->subDay()->toDateString(), $now->toDateString()], true)) {
            $fail('Absen hanya untuk shift hari ini (atau shift semalam yang belum selesai).');
        }

        [$start, $end] = $shift->windowOn(CarbonImmutable::parse($date));
        $existing = Attendance::query()->where('employee_id', $employee->id)
            ->where('work_date', $date)->where('outlet_shift_id', $shift->id)->get()->keyBy(fn (Attendance $a) => $a->type->value);
        $durationReason = null;

        if ($type === AttendanceType::CheckIn) {
            if ($existing->has(AttendanceType::CheckIn->value)) {
                $fail('Kamu sudah absen masuk di shift ini.');
            }
            if (! $this->checkInOpen($start, $end, $now)) {
                $fail('Absen masuk shift ini dibuka '.config('absensi.check_in_opens_before_minutes').' menit sebelum mulai ('.$start->format('H:i').') sampai shift selesai ('.$end->format('H:i').').');
            }
            if ($active = $this->activeCheckIn($employee, $now)) {
                $fail($this->activeCheckInMessage($active));
            }
        } else {
            if (! $existing->has(AttendanceType::CheckIn->value)) {
                $fail('Absen masuk dulu sebelum absen pulang.');
            }
            if ($existing->has(AttendanceType::CheckOut->value)) {
                $fail('Kamu sudah absen pulang di shift ini.');
            }
            if (! $this->checkOutOpen($start, $end, $now)) {
                $fail('Absen pulang shift ini sudah ditutup (batas '.$end->addMinutes((int) config('absensi.check_out_grace_minutes'))->format('d M H:i').'). Hubungi admin.');
            }
            $worked = (int) floor($existing->get(AttendanceType::CheckIn->value)->recorded_at->diffInMinutes($now, false));
            if ($worked < (int) config('absensi.min_work_minutes')) {
                $durationReason = "Durasi kerja hanya {$worked} menit";
            }
        }
        $timing = $this->timing($type, $start, $end, $now);

        $slot = ScheduleSlot::query()->where('employee_id', $employee->id)
            ->where('date', $date)->where('outlet_shift_id', $shift->id)->first();
        [$position, $locationReason] = $this->checkLocation($outlet, $location);
        $reasons = array_filter([
            $slot ? null : "Tidak terjadwal di {$shift->label} {$outlet->name}",
            $locationReason,
            $durationReason,
        ]);

        try {
            return Attendance::create($timing + $position + [
                'employee_id' => $employee->id,
                'outlet_id' => $outlet->id,
                'outlet_shift_id' => $shift->id,
                'work_date' => $date,
                'schedule_slot_id' => $slot?->id,
                'type' => $type,
                'recorded_at' => $now,
                'is_flagged' => $reasons !== [],
                'flag_reason' => $reasons ? mb_substr(implode(' · ', $reasons), 0, 255) : null,
                'ip' => $ip,
                'user_agent' => $userAgent !== null ? substr($userAgent, 0, 255) : null,
            ]);
        } catch (UniqueConstraintViolationException) {
            $fail($type === AttendanceType::CheckIn ? 'Kamu sudah absen masuk di shift ini.' : 'Kamu sudah absen pulang di shift ini.');
        }
    }

    /**
     * Kolom terlambat/pulang awal untuk absen pada jam $at di shift [$start, $end].
     *
     * @return array{late_minutes?: ?int, early_minutes?: ?int}
     */
    public function timing(AttendanceType $type, CarbonInterface $start, CarbonInterface $end, CarbonInterface $at): array
    {
        $tolerance = (int) config('absensi.late_tolerance_minutes');

        if ($type === AttendanceType::CheckIn) {
            $late = (int) floor($start->diffInMinutes($at, false));

            return ['late_minutes' => $late > $tolerance ? $late : null];
        }
        $early = (int) floor($at->diffInMinutes($end, false));

        return ['early_minutes' => $early > $tolerance ? $early : null];
    }

    /**
     * Absen masuk karyawan yang belum absen pulang dan jendela pulangnya masih buka (absen yang ditolak admin diabaikan).
     */
    public function activeCheckIn(Employee $employee, ?CarbonInterface $now = null): ?Attendance
    {
        $now = CarbonImmutable::instance($now ?? now());
        $grace = (int) config('absensi.check_out_grace_minutes');
        $records = Attendance::query()->with('outletShift.outlet')->where('employee_id', $employee->id)
            ->whereIn('work_date', [$now->subDay()->toDateString(), $now->toDateString()])->get();
        $checkedOut = $records->where('type', AttendanceType::CheckOut)
            ->map(fn (Attendance $a) => $a->outlet_shift_id.'|'.$a->work_date->toDateString());

        return $records
            ->where('type', AttendanceType::CheckIn)
            ->reject(fn (Attendance $a) => $a->isRejected() || $checkedOut->contains($a->outlet_shift_id.'|'.$a->work_date->toDateString()))
            ->filter(fn (Attendance $a) => $now->lte($a->outletShift->windowOn($a->work_date)[1]->addMinutes($grace)))
            ->sortByDesc('recorded_at')
            ->first();
    }

    public function activeCheckInMessage(Attendance $active): string
    {
        return "Kamu masih tercatat masuk di {$active->outletShift->label} {$active->outletShift->outlet->name} sejak {$active->recorded_at->format('H:i')}. Absen pulang dulu di shift itu.";
    }

    private function isSameShift(Attendance $attendance, OutletShift $shift, string $date): bool
    {
        return $attendance->outlet_shift_id === $shift->id && $attendance->work_date->toDateString() === $date;
    }

    /**
     * @param  Collection<int, Attendance>  $records
     * @return array{shift: OutletShift, outlet: Outlet, date: string, slot: ?ScheduleSlot, starts_at: CarbonImmutable, ends_at: CarbonImmutable, check_in: ?Attendance, check_out: ?Attendance, can_check_in: bool, can_check_out: bool}
     */
    private function describe(OutletShift $shift, string $date, ?ScheduleSlot $slot, Collection $records, CarbonImmutable $now): array
    {
        [$start, $end] = $shift->windowOn(CarbonImmutable::parse($date));
        $mine = $records->where('outlet_shift_id', $shift->id)->filter(fn (Attendance $a) => $a->work_date->toDateString() === $date);
        $in = $mine->firstWhere('type', AttendanceType::CheckIn);
        $out = $mine->firstWhere('type', AttendanceType::CheckOut);

        return [
            'shift' => $shift,
            'outlet' => $shift->outlet,
            'date' => $date,
            'slot' => $slot,
            'starts_at' => $start,
            'ends_at' => $end,
            'check_in' => $in,
            'check_out' => $out,
            'can_check_in' => ! $in && $this->checkInOpen($start, $end, $now),
            'can_check_out' => $in && ! $out && $this->checkOutOpen($start, $end, $now),
        ];
    }

    private function checkInOpen(CarbonImmutable $start, CarbonImmutable $end, CarbonImmutable $now): bool
    {
        return $now->gte($start->subMinutes((int) config('absensi.check_in_opens_before_minutes'))) && $now->lte($end);
    }

    private function checkOutOpen(CarbonImmutable $start, CarbonImmutable $end, CarbonImmutable $now): bool
    {
        return $now->gte($start) && $now->lte($end->addMinutes((int) config('absensi.check_out_grace_minutes')));
    }

    /**
     * @param  array{latitude: ?float, longitude: ?float, accuracy: ?float}|null  $location
     * @return array{0: array<string, mixed>, 1: ?string} [kolom posisi, alasan ditandai]
     */
    private function checkLocation(Outlet $outlet, ?array $location): array
    {
        $lat = $location['latitude'] ?? null;
        $lng = $location['longitude'] ?? null;
        $acc = isset($location['accuracy']) ? (int) round($location['accuracy']) : null;
        $position = ['latitude' => $lat, 'longitude' => $lng, 'accuracy_m' => $acc];

        if (! $outlet->hasCoordinates()) {
            return [$position, 'Outlet belum punya koordinat, lokasi tidak bisa dicek'];
        }

        $check = $this->geofence->check($outlet, $lat, $lng, $location['accuracy'] ?? null);
        $position['distance_m'] = $check['distance_m'];

        return [$position, match (true) {
            $check['distance_m'] === null => 'Lokasi HP tidak tersedia',
            ! $check['inside'] => "Di luar outlet (±{$check['distance_m']} m dari titik outlet)",
            default => $check['flag'],
        }];
    }
}
