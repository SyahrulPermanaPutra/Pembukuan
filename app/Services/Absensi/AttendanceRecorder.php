<?php

namespace App\Services\Absensi;

use App\Enums\AttendanceType;
use App\Models\Attendance;
use App\Models\AuditLog;
use App\Models\BusinessLine;
use App\Models\Employee;
use App\Models\Outlet;
use App\Models\OutletShift;
use App\Models\OvertimeRequest;
use App\Models\ScheduleSlot;
use App\Support\Geo;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Absen masuk & pulang dari HP karyawan, per shift outlet.
 *
 * - Masuk dibuka `check_in_opens_before_minutes` sebelum shift mulai sampai shift selesai;
 *   pulang dibuka sejak shift mulai (setelah absen masuk) sampai `check_out_grace_minutes` sesudahnya.
 * - Tanggal kerja = tanggal shift dimulai (shift lewat tengah malam tetap di tanggal mulainya).
 * - Masuk lewat dari jam mulai + toleransi → late_minutes; pulang sebelum jam selesai − toleransi → early_minutes.
 *   Jadwal dengan lembur (ScheduleSlot::window): jam mulai dimajukan / jam selesai dimundurkan sebesar lembur.
 * - Lokasi HP wajib: absen tanpa koordinat valid ditolak (foto tidak disimpan), agar jarak ke outlet selalu tercatat.
 * - Ditandai untuk ditinjau admin bila: tidak terjadwal di shift itu, outlet belum punya koordinat,
 *   di luar radius outlet, akurasi GPS rendah, atau durasi kerja di bawah `min_work_minutes`. Absen tetap tersimpan.
 * - 1 absen masuk & 1 absen pulang per (karyawan, tanggal kerja, shift outlet).
 * - Tidak bisa absen masuk shift lain selama masih ada absen masuk yang belum absen pulang
 *   (dan jendela pulangnya belum tutup), mis. masih tercatat di outlet lain.
 * - Tidak bisa absen masuk shift yang jamnya bentrok lebih dari `max_shift_overlap_minutes` dengan shift
 *   yang sudah diabsen (mis. Sore Keputih lalu Sore Ketintang). Pindah outlet di tengah shift lewat admin.
 * - Absen masuk bisa dibatalkan karyawan dalam `cancel_window_minutes` (salah pilih outlet); absen yang
 *   dibatalkan tetap tersimpan tetapi diabaikan, dan shift itu boleh diabsen lagi.
 * - Lini tanpa stasiun (Degan) hanya absen masuk: slip gaji hanya memakai absen masuk, jadi tidak ada
 *   absen pulang dan absen masuk tidak menahan absen shift lain (bentrok jam tetap dicek). Lini berstasiun tetap absen pulang.
 * - Lembur dadakan (OvertimeReview): absen pulang boleh membawa "Saya lembur" + siapa yang menyuruh + alasan;
 *   hanya setelah jam selesai shift, menit = jam pulang − jam selesai. Menunggu persetujuan owner.
 */
class AttendanceRecorder
{
    public const UPCOMING = 'upcoming';   // belum dibuka

    public const CHECK_IN = 'check_in';   // bisa absen masuk

    public const CHECK_OUT = 'check_out'; // bisa absen pulang

    public const DONE = 'done';           // masuk & pulang tercatat

    public const MISSED = 'missed';       // jendela absen sudah lewat

    public const BLOCKED = 'blocked';     // jendela buka, tetapi masih tercatat di shift lain / bentrok

    public function __construct(private Geofence $geofence) {}

    /**
     * Shift jadwal karyawan hari ini (dan shift semalam yang belum lewat batas pulang), plus shift
     * tanpa jadwal yang sudah ia absen masuk. Shift yang belum dibuka tetap tampil (tombol nonaktif).
     *
     * @return list<array{shift: OutletShift, outlet: Outlet, date: string, slot: ?ScheduleSlot, starts_at: CarbonImmutable, ends_at: CarbonImmutable, check_in: ?Attendance, check_out: ?Attendance, can_check_in: bool, can_check_out: bool, can_cancel: bool, blocked_reason: ?string, status: string, note: string}>
     */
    public function openShifts(Employee $employee, ?CarbonInterface $now = null): array
    {
        $now = CarbonImmutable::instance($now ?? now());
        $dates = [$now->subDay()->toDateString(), $now->toDateString()];

        $records = Attendance::query()->notCancelled()->where('employee_id', $employee->id)->whereIn('work_date', $dates)->get();
        $slots = ScheduleSlot::query()->with('outletShift.outlet')
            ->where('employee_id', $employee->id)->whereIn('date', $dates)->get();

        $candidates = $slots->map(fn (ScheduleSlot $s) => [$s->outletShift, $s->date->toDateString(), $s]);
        $unscheduled = $records->whereNull('schedule_slot_id')->unique(fn (Attendance $a) => $a->outlet_shift_id.'|'.$a->work_date->toDateString());
        foreach ($unscheduled as $record) {
            $candidates->push([$record->outletShift()->with('outlet')->first(), $record->work_date->toDateString(), null]);
        }

        $grace = (int) config('absensi.check_out_grace_minutes');
        $active = $this->activeCheckIn($employee, $now);
        $needsCheckOut = $this->requiresCheckOut($employee);

        return $candidates
            ->map(fn (array $c) => $this->describe($c[0], $c[1], $c[2], $records, $now, $needsCheckOut))
            ->map(function (array $o) use ($active, $employee) {
                if (! $o['can_check_in']) {
                    return $o;
                }
                $conflict = $this->conflictingCheckIn($employee, $o['shift'], $o['date']);
                $reason = match (true) {
                    $active && ! $this->isSameShift($active, $o['shift'], $o['date']) => $this->activeCheckInMessage($active),
                    $conflict !== null => $this->conflictMessage($conflict),
                    default => null,
                };

                return $reason ? ['can_check_in' => false, 'blocked_reason' => $reason, 'status' => self::BLOCKED, 'note' => $reason] + $o : $o;
            })
            ->filter(fn (array $o) => $now->lte($o['ends_at']->addMinutes($grace)))
            ->sortBy(fn (array $o) => $o['starts_at']->getTimestamp())
            ->values()
            ->all();
    }

    /**
     * Shift di outlet tertentu untuk absen masuk TANPA jadwal (mis. menggantikan teman):
     * semua shift hari ini (plus shift semalam yang masih berjalan) beserta kapan absen masuknya dibuka.
     * Shift yang sudah tampil di daftar jadwal karyawan tidak diulang.
     *
     * @return list<array{shift: OutletShift, date: string, starts_at: CarbonImmutable, ends_at: CarbonImmutable, can_check_in: bool, note: ?string}>
     */
    public function unscheduledShifts(Employee $employee, Outlet $outlet, ?CarbonInterface $now = null): array
    {
        $now = CarbonImmutable::instance($now ?? now());
        if ($this->activeCheckIn($employee, $now)) {
            return [];
        }
        $taken = collect($this->openShifts($employee, $now))->map(fn (array $o) => $o['shift']->id.'|'.$o['date']);
        $done = Attendance::query()->notCancelled()->where('employee_id', $employee->id)->where('type', AttendanceType::CheckIn)
            ->whereIn('work_date', [$now->subDay()->toDateString(), $now->toDateString()])
            ->get()->map(fn (Attendance $a) => $a->outlet_shift_id.'|'.$a->work_date->toDateString());
        $opensBefore = (int) config('absensi.check_in_opens_before_minutes');

        $list = [];
        foreach ($outlet->shifts()->get() as $shift) {
            foreach ([$now->subDay(), $now] as $day) {
                $key = $shift->id.'|'.$day->toDateString();
                [$start, $end] = $shift->windowOn($day);
                $isToday = $day->isSameDay($now);
                $open = $this->checkInOpen($start, $end, $now);
                // Shift kemarin hanya relevan bila masih berjalan (lewat tengah malam).
                if ((! $isToday && ! $open) || $taken->contains($key) || $done->contains($key)
                    || $this->conflictingCheckIn($employee, $shift, $day->toDateString())) {
                    continue;
                }
                $list[] = [
                    'shift' => $shift, 'date' => $day->toDateString(), 'starts_at' => $start, 'ends_at' => $end,
                    'can_check_in' => $open,
                    'note' => match (true) {
                        $open => null,
                        $now->lt($start) => 'dibuka pukul '.$start->subMinutes($opensBefore)->format('H:i'),
                        default => 'sudah lewat',
                    },
                ];
            }
        }

        usort($list, fn (array $a, array $b) => $a['starts_at'] <=> $b['starts_at']);

        return $list;
    }

    /**
     * @param  array{latitude: ?float, longitude: ?float, accuracy: ?float}|null  $location
     * @param  array{ordered_by: int, reason: string}|null  $overtime  lembur dadakan (hanya absen pulang)
     *
     * @throws ValidationException
     */
    public function record(Employee $employee, AttendanceType $type, OutletShift $shift, string $date, ?array $location, ?string $ip = null, ?string $userAgent = null, ?CarbonInterface $now = null, ?UploadedFile $photo = null, ?array $overtime = null): Attendance
    {
        $now = CarbonImmutable::instance($now ?? now());
        $outlet = $shift->outlet;
        $fail = fn (string $message) => throw ValidationException::withMessages(['attendance' => $message]);

        if (! $outlet?->is_active) {
            $fail('Outlet ini tidak aktif.');
        }
        if ($outlet->business_line_id !== $employee->business_line_id) {
            $fail('Outlet ini bukan outlet lini bisnismu.');
        }
        if (! in_array($date, [$now->subDay()->toDateString(), $now->toDateString()], true)) {
            $fail('Absen hanya untuk shift hari ini (atau shift semalam yang belum selesai).');
        }
        if (! Geo::isValidCoordinate($location['latitude'] ?? null, $location['longitude'] ?? null)) {
            $fail('Lokasi HP belum terbaca. Nyalakan GPS & izinkan akses lokasi di browser, lalu coba lagi.');
        }

        $slot = ScheduleSlot::query()->with('outletShift')->where('employee_id', $employee->id)
            ->where('date', $date)->where('outlet_shift_id', $shift->id)->first();
        // Jadwal dengan lembur: jam masuk/pulang yang diharapkan ikut maju/mundur (telat & pulang awal dihitung dari sini).
        [$start, $end] = $slot ? $slot->window() : $shift->windowOn(CarbonImmutable::parse($date));
        $records = Attendance::query()->where('employee_id', $employee->id)->where('work_date', $date)->where('outlet_shift_id', $shift->id)->get();
        $cancelled = $records->whereNotNull('cancelled_at');
        $existing = $records->whereNull('cancelled_at')->keyBy(fn (Attendance $a) => $a->type->value);
        $durationReason = null;
        $overtime = $type === AttendanceType::CheckOut ? $overtime : null;
        $overtimeMinutes = null;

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
            if ($conflict = $this->conflictingCheckIn($employee, $shift, $date)) {
                $fail($this->conflictMessage($conflict));
            }
        } else {
            if (! $this->requiresCheckOut($employee)) {
                $fail('Lini bisnismu tidak memakai absen pulang; cukup absen masuk.');
            }
            if (! $existing->has(AttendanceType::CheckIn->value)) {
                $fail('Absen masuk dulu sebelum absen pulang.');
            }
            if ($existing->has(AttendanceType::CheckOut->value)) {
                $fail('Kamu sudah absen pulang di shift ini.');
            }
            if (! $this->checkOutOpen($start, $end, $now)) {
                $fail('Absen pulang shift ini sudah ditutup (batas '.$end->addMinutes((int) config('absensi.check_out_grace_minutes'))->format('d M H:i').'). Hubungi admin.');
            }
            if ($overtime !== null) {
                $overtimeMinutes = (int) floor($end->diffInMinutes($now, false));
                if ($overtimeMinutes < 1) {
                    $fail('Lembur hanya bisa diajukan setelah jam selesai shift ('.$end->format('H:i').'). Hilangkan centang "Saya lembur".');
                }
                if (! array_key_exists($overtime['ordered_by'], app(OvertimeReview::class)->ordererOptions($employee))) {
                    $fail('Pilih owner/manajer yang menyuruh lembur dari daftar.');
                }
            }
            $worked = (int) floor($existing->get(AttendanceType::CheckIn->value)->recorded_at->diffInMinutes($now, false));
            if ($worked < (int) config('absensi.min_work_minutes')) {
                $durationReason = "Durasi kerja hanya {$worked} menit";
            }
        }
        $timing = $this->timing($type, $start, $end, $now);
        [$position, $locationReason] = $this->checkLocation($outlet, $location);
        $reasons = array_filter([
            $slot ? null : "Tidak terjadwal di {$shift->label} {$outlet->name}",
            $locationReason,
            $durationReason,
        ]);

        // Foto disimpan setelah semua aturan lolos; bila menyimpan absen gagal, fotonya ikut dihapus.
        $photoPath = $photo?->storeAs(
            'attendance-photos/'.$now->format('Y/m'),
            $employee->code.'-'.$type->value.'-'.$now->format('Ymd-His').'-'.Str::lower(Str::random(6)).'.'.($photo->extension() ?: 'jpg'),
            config('absensi.photo_disk'),
        ) ?: null;

        try {
            // Absen masuk yang dibatalkan memakai kunci unik yang sama; jejaknya sudah ada di audit log.
            $cancelled->each->delete();

            return DB::transaction(function () use ($timing, $position, $photoPath, $employee, $outlet, $shift, $date, $slot, $type, $now, $reasons, $ip, $userAgent, $overtime, $overtimeMinutes) {
                $attendance = Attendance::create($timing + $position + [
                    'photo_path' => $photoPath,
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
                if ($overtime !== null) {
                    OvertimeRequest::create([
                        'attendance_id' => $attendance->id, 'employee_id' => $employee->id, 'outlet_id' => $outlet->id,
                        'outlet_shift_id' => $shift->id, 'work_date' => $date, 'minutes' => $overtimeMinutes,
                        'ordered_by' => $overtime['ordered_by'], 'reason' => $overtime['reason'],
                    ]);
                }

                return $attendance;
            });
        } catch (UniqueConstraintViolationException) {
            Attendance::deletePhoto($photoPath);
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
        if ($type === AttendanceType::CheckIn) {
            $late = (int) floor($start->diffInMinutes($at, false));

            return ['late_minutes' => $late > (int) config('absensi.late_tolerance_minutes') ? $late : null];
        }
        $early = (int) floor($at->diffInMinutes($end, false));

        return ['early_minutes' => $early > (int) config('absensi.early_tolerance_minutes') ? $early : null];
    }

    /**
     * Absen pulang hanya untuk lini berstasiun (BusinessLine::usesCheckOut); Degan cukup absen masuk.
     */
    public function requiresCheckOut(Employee $employee): bool
    {
        return BusinessLine::usesCheckOut($employee->business_line_id);
    }

    /**
     * Absen masuk karyawan yang belum absen pulang dan jendela pulangnya masih buka (absen yang ditolak admin diabaikan).
     * Selalu null untuk lini tanpa absen pulang.
     */
    public function activeCheckIn(Employee $employee, ?CarbonInterface $now = null): ?Attendance
    {
        if (! $this->requiresCheckOut($employee)) {
            return null;
        }
        $now = CarbonImmutable::instance($now ?? now());
        $grace = (int) config('absensi.check_out_grace_minutes');
        $records = Attendance::query()->notCancelled()->with(['outletShift.outlet', 'scheduleSlot.outletShift'])->where('employee_id', $employee->id)
            ->whereIn('work_date', [$now->subDay()->toDateString(), $now->toDateString()])->get();
        $checkedOut = $records->where('type', AttendanceType::CheckOut)
            ->map(fn (Attendance $a) => $a->outlet_shift_id.'|'.$a->work_date->toDateString());

        return $records
            ->where('type', AttendanceType::CheckIn)
            ->reject(fn (Attendance $a) => $a->isRejected() || $checkedOut->contains($a->outlet_shift_id.'|'.$a->work_date->toDateString()))
            ->filter(fn (Attendance $a) => $now->lte(($a->scheduleSlot?->window() ?? $a->outletShift->windowOn($a->work_date))[1]->addMinutes($grace)))
            ->sortByDesc('recorded_at')
            ->first();
    }

    public function activeCheckInMessage(Attendance $active): string
    {
        return "Kamu masih tercatat masuk di {$active->outletShift->label} {$active->outletShift->outlet->name} sejak {$active->recorded_at->format('H:i')}. Absen pulang dulu di shift itu.";
    }

    /**
     * Absen masuk (tidak dibatalkan/ditolak) di shift lain yang jamnya bentrok lebih dari batas dengan shift ini.
     */
    public function conflictingCheckIn(Employee $employee, OutletShift $shift, string $date): ?Attendance
    {
        $day = CarbonImmutable::parse($date);
        [$start, $end] = $shift->windowOn($day);
        $limit = (int) config('absensi.max_shift_overlap_minutes');

        return Attendance::query()->notCancelled()->with('outletShift.outlet')
            ->where('employee_id', $employee->id)->where('type', AttendanceType::CheckIn)
            ->whereIn('work_date', [$day->subDay()->toDateString(), $date, $day->addDay()->toDateString()])
            ->get()
            ->reject(fn (Attendance $a) => $a->isRejected() || $this->isSameShift($a, $shift, $date))
            ->first(function (Attendance $a) use ($start, $end, $limit) {
                [$otherStart, $otherEnd] = $a->outletShift->windowOn($a->work_date);
                $overlapStart = $start->max($otherStart);
                $overlapEnd = $end->min($otherEnd);

                return $overlapEnd->gt($overlapStart) && $overlapStart->diffInMinutes($overlapEnd) > $limit;
            });
    }

    public function conflictMessage(Attendance $conflict): string
    {
        return "Kamu sudah absen {$conflict->outletShift->label} di {$conflict->outletShift->outlet->name} pada jam yang sama. Bila dipindah outlet, minta admin memindahkan absenmu.";
    }

    /**
     * Batalkan absen masuk sendiri (salah pilih outlet): maksimal `cancel_window_minutes` setelah absen,
     * belum absen pulang, dan belum ditinjau/dikoreksi admin.
     *
     * @throws ValidationException
     */
    public function cancel(Employee $employee, Attendance $attendance, ?CarbonInterface $now = null): void
    {
        $now = CarbonImmutable::instance($now ?? now());
        $fail = fn (string $message) => throw ValidationException::withMessages(['attendance' => $message]);

        if ($attendance->employee_id !== $employee->id || $attendance->type !== AttendanceType::CheckIn || $attendance->isCancelled()) {
            $fail('Absen ini tidak bisa dibatalkan.');
        }
        if (! $this->canCancel($attendance, $now)) {
            $fail('Absen masuk hanya bisa dibatalkan '.config('absensi.cancel_window_minutes').' menit setelah absen, sebelum absen pulang, dan sebelum ditinjau admin. Hubungi admin.');
        }

        $attendance->update(['cancelled_at' => $now, 'is_flagged' => false]);
        AuditLog::record('attendance_cancelled', "attendance:{$attendance->id}", "{$attendance->outletShift->label} {$attendance->outletShift->outlet->name}, masuk {$attendance->recorded_at->format('Y-m-d H:i')}");
    }

    public function canCancel(Attendance $attendance, ?CarbonInterface $now = null): bool
    {
        $now = CarbonImmutable::instance($now ?? now());

        return $attendance->type === AttendanceType::CheckIn
            && ! $attendance->isCancelled()
            && $attendance->review_status === null
            && ! $attendance->isCorrected()
            && $now->lte($attendance->recorded_at->addMinutes((int) config('absensi.cancel_window_minutes')))
            && ! Attendance::query()->notCancelled()->where('employee_id', $attendance->employee_id)
                ->where('work_date', $attendance->work_date->toDateString())->where('outlet_shift_id', $attendance->outlet_shift_id)
                ->where('type', AttendanceType::CheckOut)->exists();
    }

    private function isSameShift(Attendance $attendance, OutletShift $shift, string $date): bool
    {
        return $attendance->outlet_shift_id === $shift->id && $attendance->work_date->toDateString() === $date;
    }

    /**
     * @param  Collection<int, Attendance>  $records
     * @return array{shift: OutletShift, outlet: Outlet, date: string, slot: ?ScheduleSlot, starts_at: CarbonImmutable, ends_at: CarbonImmutable, check_in: ?Attendance, check_out: ?Attendance, can_check_in: bool, can_check_out: bool, can_cancel: bool, blocked_reason: ?string, status: string, note: string}
     */
    private function describe(OutletShift $shift, string $date, ?ScheduleSlot $slot, Collection $records, CarbonImmutable $now, bool $needsCheckOut = true): array
    {
        [$start, $end] = $slot ? $slot->window() : $shift->windowOn(CarbonImmutable::parse($date));
        $mine = $records->where('outlet_shift_id', $shift->id)->filter(fn (Attendance $a) => $a->work_date->toDateString() === $date);
        $in = $mine->firstWhere('type', AttendanceType::CheckIn);
        $out = $mine->firstWhere('type', AttendanceType::CheckOut);

        $canIn = ! $in && $this->checkInOpen($start, $end, $now);
        $canOut = $needsCheckOut && $in && ! $out && $this->checkOutOpen($start, $end, $now);
        $inOpensAt = $start->subMinutes((int) config('absensi.check_in_opens_before_minutes'));
        $outClosesAt = $end->addMinutes((int) config('absensi.check_out_grace_minutes'));
        $at = fn (CarbonImmutable $t) => $t->isSameDay($now) ? $t->format('H:i') : $t->translatedFormat('D d M H:i');

        [$status, $note] = match (true) {
            $in && $out => [self::DONE, 'Absen masuk & pulang sudah tercatat.'],
            $in && ! $needsCheckOut => [self::DONE, 'Absen masuk sudah tercatat. Tidak perlu absen pulang.'],
            $canIn => [self::CHECK_IN, 'Absen masuk dibuka sampai '.$at($end).'.'],
            $canOut => [self::CHECK_OUT, 'Absen pulang bisa sampai '.$at($outClosesAt).'.'],
            ! $in && $now->lt($inOpensAt) => [self::UPCOMING, 'Absen masuk dibuka pukul '.$at($inOpensAt).'.'],
            ! $in => [self::MISSED, 'Absen masuk terlewat (ditutup '.$at($end).'). Hubungi admin bila kamu masuk kerja.'],
            $now->lt($start) => [self::UPCOMING, 'Sudah absen masuk. Absen pulang dibuka pukul '.$at($start).'.'],
            default => [self::MISSED, 'Absen pulang terlewat (ditutup '.$at($outClosesAt).'). Hubungi admin.'],
        };

        return [
            'shift' => $shift,
            'outlet' => $shift->outlet,
            'date' => $date,
            'slot' => $slot,
            'starts_at' => $start,
            'ends_at' => $end,
            'check_in' => $in,
            'check_out' => $out,
            'can_check_in' => $canIn,
            'can_check_out' => $canOut,
            'can_cancel' => $in && ! $out && $this->canCancel($in, $now),
            'blocked_reason' => null,
            'status' => $status,
            'note' => $note,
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
            ! $check['inside'] => "Di luar outlet (±{$check['distance_m']} m dari titik outlet)",
            default => $check['flag'],
        }];
    }
}
