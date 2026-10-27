<?php

namespace App\Services\Absensi;

use App\Enums\AttendanceReviewStatus;
use App\Enums\AttendanceType;
use App\Models\Attendance;
use App\Models\AuditLog;
use App\Models\OutletShift;
use App\Models\ScheduleSlot;
use App\Models\User;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Tindakan admin atas absen: terima / tolak (dengan catatan), koreksi jam, isi absen pulang
 * yang terlupa, dan pindahkan karyawan ke outlet/shift lain di tengah shift. Jam asli dari HP disimpan di original_recorded_at; semua tindakan masuk audit log.
 */
class AttendanceReview
{
    public function __construct(private AttendanceRecorder $recorder) {}

    public function approve(Attendance $attendance, User $admin, ?string $note = null): void
    {
        $this->decide($attendance, $admin, AttendanceReviewStatus::Approved, $note);
    }

    public function reject(Attendance $attendance, User $admin, string $note): void
    {
        $this->decide($attendance, $admin, AttendanceReviewStatus::Rejected, $note);
    }

    /**
     * Ubah jam absen. Terlambat/pulang awal dihitung ulang; status tinjauan tidak berubah.
     *
     * @throws ValidationException
     */
    public function correctTime(Attendance $attendance, User $admin, CarbonInterface $at, string $note): void
    {
        $at = CarbonImmutable::instance($at)->startOfMinute();
        $this->assertPlausible($attendance, $attendance->type, $at);

        $old = $attendance->recorded_at;
        $attendance->update($this->recorder->timing($attendance->type, ...$this->window($attendance, $at)) + [
            'recorded_at' => $at,
            'original_recorded_at' => $attendance->original_recorded_at ?? $old,
            'corrected_by' => $admin->id,
            'corrected_at' => now(),
            'correction_note' => $note,
        ]);
        AuditLog::record('attendance_corrected', "attendance:{$attendance->id}", "{$old->format('Y-m-d H:i')} → {$at->format('Y-m-d H:i')}: {$note}");
    }

    /**
     * Buat absen pulang untuk absen masuk yang belum punya pasangan (mis. karyawan lupa absen pulang).
     *
     * @throws ValidationException
     */
    public function addCheckOut(Attendance $checkIn, User $admin, CarbonInterface $at, string $note): Attendance
    {
        $at = CarbonImmutable::instance($at)->startOfMinute();
        if ($checkIn->type !== AttendanceType::CheckIn) {
            $this->fail('Absen pulang hanya bisa diisi dari absen masuk.');
        }
        $this->assertPlausible($checkIn, AttendanceType::CheckOut, $at);

        try {
            $checkOut = Attendance::create($this->recorder->timing(AttendanceType::CheckOut, ...$this->window($checkIn, $at)) + [
                'employee_id' => $checkIn->employee_id,
                'outlet_id' => $checkIn->outlet_id,
                'outlet_shift_id' => $checkIn->outlet_shift_id,
                'work_date' => $checkIn->work_date->toDateString(),
                'schedule_slot_id' => $checkIn->schedule_slot_id,
                'type' => AttendanceType::CheckOut,
                'recorded_at' => $at,
                'is_flagged' => false,
                'review_status' => AttendanceReviewStatus::Approved,
                'reviewed_by' => $admin->id,
                'reviewed_at' => now(),
                'corrected_by' => $admin->id,
                'corrected_at' => now(),
                'correction_note' => $note,
            ]);
        } catch (UniqueConstraintViolationException) {
            $this->fail('Shift ini sudah punya absen pulang.');
        }
        AuditLog::record('attendance_checkout_added', "attendance:{$checkOut->id}", "{$at->format('Y-m-d H:i')}: {$note}");

        return $checkOut;
    }

    /**
     * Pindah outlet di tengah shift: shift lama ditutup (absen pulang) dan shift tujuan dibuka (absen masuk)
     * pada jam pindah. Keduanya dianggap diterima dan tidak dihitung terlambat/pulang awal.
     *
     * @return array{0: Attendance, 1: Attendance} [absen pulang shift lama, absen masuk shift tujuan]
     *
     * @throws ValidationException
     */
    public function moveToShift(Attendance $checkIn, User $admin, OutletShift $target, CarbonInterface $at, string $note): array
    {
        $at = CarbonImmutable::instance($at)->startOfMinute();
        if ($checkIn->type !== AttendanceType::CheckIn || $checkIn->isCancelled()) {
            $this->fail('Hanya absen masuk yang bisa dipindahkan.');
        }
        if ($this->partnerOf($checkIn)) {
            $this->fail('Shift ini sudah absen pulang; pindahkan sebelum absen pulang.');
        }
        if ($target->id === $checkIn->outlet_shift_id) {
            $this->fail('Pilih shift tujuan yang berbeda.');
        }
        if (! $target->outlet?->is_active) {
            $this->fail('Outlet tujuan tidak aktif.');
        }
        if ($at->lte($checkIn->recorded_at) || $at->gt(now())) {
            $this->fail('Jam pindah harus sesudah absen masuk ('.$checkIn->recorded_at->format('H:i').') dan tidak di masa depan.');
        }
        $this->assertPlausible($checkIn, AttendanceType::CheckOut, $at);

        $date = $checkIn->work_date->toDateString();
        [$targetStart, $targetEnd] = $target->windowOn($checkIn->work_date);
        if ($at->lt($targetStart->subMinutes((int) config('absensi.check_in_opens_before_minutes'))) || $at->gt($targetEnd)) {
            $this->fail("Jam pindah di luar jam {$target->label} {$target->outlet->name} ({$targetStart->format('H:i')}–{$targetEnd->format('H:i')}).");
        }
        $existing = Attendance::query()->where('employee_id', $checkIn->employee_id)->where('work_date', $date)
            ->where('outlet_shift_id', $target->id)->where('type', AttendanceType::CheckIn)->first();
        if ($existing && ! $existing->isCancelled()) {
            $this->fail("Karyawan sudah absen masuk di {$target->label} {$target->outlet->name}.");
        }

        $from = "{$checkIn->outletShift->label} {$checkIn->outletShift->outlet->name}";
        $to = "{$target->label} {$target->outlet->name}";
        $adminFields = [
            'is_flagged' => false,
            'review_status' => AttendanceReviewStatus::Approved,
            'reviewed_by' => $admin->id,
            'reviewed_at' => now(),
            'corrected_by' => $admin->id,
            'corrected_at' => now(),
        ];

        [$checkOut, $newCheckIn] = DB::transaction(function () use ($checkIn, $target, $date, $at, $note, $from, $to, $existing, $adminFields) {
            $existing?->delete();
            $checkOut = Attendance::create($adminFields + [
                'employee_id' => $checkIn->employee_id,
                'outlet_id' => $checkIn->outlet_id,
                'outlet_shift_id' => $checkIn->outlet_shift_id,
                'work_date' => $date,
                'schedule_slot_id' => $checkIn->schedule_slot_id,
                'type' => AttendanceType::CheckOut,
                'recorded_at' => $at,
                'correction_note' => mb_substr("Dipindah ke {$to}: {$note}", 0, 255),
            ]);
            $newCheckIn = Attendance::create($adminFields + [
                'employee_id' => $checkIn->employee_id,
                'outlet_id' => $target->outlet_id,
                'outlet_shift_id' => $target->id,
                'work_date' => $date,
                'schedule_slot_id' => ScheduleSlot::query()->where('employee_id', $checkIn->employee_id)
                    ->where('date', $date)->where('outlet_shift_id', $target->id)->value('id'),
                'type' => AttendanceType::CheckIn,
                'recorded_at' => $at,
                'correction_note' => mb_substr("Dipindah dari {$from}: {$note}", 0, 255),
            ]);

            return [$checkOut, $newCheckIn];
        });
        AuditLog::record('attendance_moved', "attendance:{$checkIn->id}", "{$from} → {$to} {$at->format('Y-m-d H:i')}: {$note}");

        return [$checkOut, $newCheckIn];
    }

    public function partnerOf(Attendance $attendance): ?Attendance
    {
        return Attendance::query()->notCancelled()
            ->where('employee_id', $attendance->employee_id)
            ->where('work_date', $attendance->work_date->toDateString())
            ->where('outlet_shift_id', $attendance->outlet_shift_id)
            ->whereKeyNot($attendance->id)
            ->first();
    }

    private function decide(Attendance $attendance, User $admin, AttendanceReviewStatus $status, ?string $note): void
    {
        $attendance->update([
            'is_flagged' => false,
            'review_status' => $status,
            'reviewed_by' => $admin->id,
            'reviewed_at' => now(),
            'review_note' => $note,
        ]);
        AuditLog::record("attendance_{$status->value}", "attendance:{$attendance->id}", trim(($attendance->flag_reason ?? '').($note ? " — {$note}" : '')));
    }

    /**
     * Jam harus di dalam jendela absen shift, dan masuk harus sebelum pulang.
     *
     * @throws ValidationException
     */
    private function assertPlausible(Attendance $attendance, AttendanceType $type, CarbonImmutable $at): void
    {
        [$start, $end] = $this->window($attendance);
        $from = $start->subMinutes((int) config('absensi.check_in_opens_before_minutes'));
        $until = $end->addMinutes((int) config('absensi.check_out_grace_minutes'));
        if ($at->lt($from) || $at->gt($until)) {
            $this->fail("Jam harus antara {$from->format('d M H:i')} dan {$until->format('d M H:i')}.");
        }

        $partner = $attendance->type === $type ? $this->partnerOf($attendance) : $attendance;
        if ($partner && $type === AttendanceType::CheckIn && $at->gte($partner->recorded_at)) {
            $this->fail('Jam masuk harus sebelum jam pulang ('.$partner->recorded_at->format('H:i').').');
        }
        if ($partner && $type === AttendanceType::CheckOut && $at->lte($partner->recorded_at)) {
            $this->fail('Jam pulang harus sesudah jam masuk ('.$partner->recorded_at->format('H:i').').');
        }
    }

    /**
     * @return array{0: CarbonImmutable, 1: CarbonImmutable, 2: CarbonImmutable} [mulai, selesai, jam absen]
     */
    private function window(Attendance $attendance, ?CarbonInterface $at = null): array
    {
        [$start, $end] = $attendance->outletShift->windowOn($attendance->work_date);

        return [$start, $end, CarbonImmutable::instance($at ?? $attendance->recorded_at)];
    }

    /**
     * @throws ValidationException
     */
    private function fail(string $message): never
    {
        throw ValidationException::withMessages(['attendance' => $message]);
    }
}
