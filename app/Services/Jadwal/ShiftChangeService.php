<?php

namespace App\Services\Jadwal;

use App\Enums\ScheduleNoteType;
use App\Enums\ScheduleSlotStatus;
use App\Enums\ShiftChangeStatus;
use App\Models\AuditLog;
use App\Models\Employee;
use App\Models\ScheduleNote;
use App\Models\ScheduleSlot;
use App\Models\ShiftChangeRequest;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Pengajuan perubahan jadwal di luar jendela request (pengganti request dadakan otomatis).
 * Tukar shift sehari-hari diatur sendiri lewat WhatsApp; pengajuan ini adalah informasi resmi ke admin
 * untuk menyesuaikan jadwal. Admin atau manajer yang memutuskan; pengganti diusulkan dengan aturan yang sama
 * seperti generator dan bisa diganti admin.
 */
class ShiftChangeService
{
    public const ADJUSTED_BY = 'pengajuan perubahan';

    public function __construct(private SubstituteFinder $finder) {}

    public function submit(Employee $employee, string $date, string $shift, string $reason): ShiftChangeRequest
    {
        $date = Carbon::parse($date)->toDateString();

        if ($date < today()->toDateString()) {
            throw ValidationException::withMessages(['date' => 'Tanggal yang sudah lewat tidak bisa diubah.']);
        }
        if (! in_array($shift, ShiftRequestService::choices($employee->business_line_id), true)) {
            throw ValidationException::withMessages(['requested_shift' => 'Pilihan shift tidak valid.']);
        }
        if ($employee->shiftChangeRequests()->where('date', $date)->where('status', ShiftChangeStatus::Pending)->exists()) {
            throw ValidationException::withMessages(['date' => 'Masih ada pengajuan untuk tanggal ini yang menunggu keputusan.']);
        }

        $request = $employee->shiftChangeRequests()->create([
            'date' => $date,
            'requested_shift' => $shift,
            'reason' => $reason,
            'status' => ShiftChangeStatus::Pending,
        ]);
        AuditLog::record('shift_change_submitted', "shift_change_request:{$request->id}", "{$date} → {$shift}");

        return $request;
    }

    public function cancel(ShiftChangeRequest $request, Employee $employee): void
    {
        abort_unless($request->employee_id === $employee->id && $request->isPending(), 403);
        $request->update(['status' => ShiftChangeStatus::Cancelled]);
    }

    /**
     * Akun panel (admin / manajer) yang memutuskan pengajuan perubahan.
     */
    public function canDecide(User $decider, ShiftChangeRequest $request): bool
    {
        return $decider->canViewPanel();
    }

    /**
     * Usulan pengganti untuk slot yang akan ditinggalkan (untuk ditampilkan ke approver).
     */
    public function suggestedSubstitute(ShiftChangeRequest $request): ?Employee
    {
        $slot = $this->currentSlots($request)->first(fn (ScheduleSlot $s) => $request->isLeave() || $s->outletShift->name !== $request->requested_shift);

        return $slot ? $this->finder->best($slot->outletShift, $request->date->toDateString(), [$request->employee_id], $slot->station_id) : null;
    }

    public function approve(ShiftChangeRequest $request, User $decider, ?int $substituteId = null, ?string $note = null): void
    {
        abort_unless($request->isPending() && $this->canDecide($decider, $request), 403);
        if ($request->date->toDateString() < today()->toDateString()) {
            throw ValidationException::withMessages(['request' => 'Tanggal pengajuan sudah lewat, tidak bisa disetujui. Tolak atau biarkan kedaluwarsa.']);
        }

        DB::transaction(function () use ($request, $decider, $substituteId, $note) {
            $request = $this->lockPending($request);
            $date = $request->date->toDateString();
            $employee = $request->employee;

            // Kunci semua slot tanggal itu agar dua persetujuan bersamaan tidak memakai pengganti yang sama.
            ScheduleSlot::query()->where('date', $date)->lockForUpdate()->get();

            $employee->shiftRequests()->where('date', $date)->delete();
            $employee->shiftRequests()->create(['date' => $date, 'shift' => $request->requested_shift]);

            $usedSubstitute = null;
            $current = $this->currentSlots($request);

            if (ScheduleSlot::query()->where('date', $date)->exists()) {
                if (! $request->isLeave() && ! $current->contains(fn (ScheduleSlot $s) => $s->outletShift->name === $request->requested_shift)) {
                    $this->takeEmptySlot($request, $employee);
                }

                $leaving = $current->filter(fn (ScheduleSlot $s) => $request->isLeave() || $s->outletShift->name !== $request->requested_shift);
                $exclude = [$employee->id];
                foreach ($leaving->values() as $i => $slot) {
                    $substitute = ($i === 0 && $substituteId)
                        ? $this->validatedSubstitute($substituteId, $date, $employee)
                        : $this->finder->best($slot->outletShift, $date, $exclude, $slot->station_id);
                    $usedSubstitute ??= $substitute;
                    if ($substitute) {
                        $exclude[] = $substitute->id;
                    }

                    $slot->update($substitute
                        ? ['employee_id' => $substitute->id, 'status' => ScheduleSlotStatus::Filled, 'note' => "Menggantikan {$employee->code} (pengajuan disetujui)", 'adjusted_by' => self::ADJUSTED_BY]
                        : ['employee_id' => null, 'status' => ScheduleSlotStatus::Empty, 'note' => "Ditinggal {$employee->code} (pengajuan disetujui), belum ada pengganti", 'adjusted_by' => self::ADJUSTED_BY]);
                }
            }

            $request->update([
                'status' => ShiftChangeStatus::Approved,
                'substitute_employee_id' => $usedSubstitute?->id,
                'decided_by_type' => 'user',
                'decided_by_id' => $decider->id,
                'decision_note' => $note,
                'decided_at' => now(),
            ]);

            ScheduleNote::log($date, ScheduleNoteType::LastMinuteRequest,
                "Pengajuan {$employee->code} ({$request->requested_shift}) disetujui"
                .($usedSubstitute ? ", digantikan {$usedSubstitute->code}." : '.'),
                $current->first()?->outlet_id, $employee->id);
            AuditLog::record('shift_change_approved', "shift_change_request:{$request->id}", $note);
        });
    }

    public function reject(ShiftChangeRequest $request, User $decider, ?string $note = null): void
    {
        abort_unless($request->isPending() && $this->canDecide($decider, $request), 403);

        DB::transaction(function () use ($request, $decider, $note) {
            $request = $this->lockPending($request);
            $request->update([
                'status' => ShiftChangeStatus::Rejected,
                'decided_by_type' => 'user',
                'decided_by_id' => $decider->id,
                'decision_note' => $note,
                'decided_at' => now(),
            ]);
            AuditLog::record('shift_change_rejected', "shift_change_request:{$request->id}", $note);
        });
    }

    /**
     * Kunci & baca ulang pengajuan: dua admin yang memutuskan bersamaan tidak boleh memprosesnya dua kali.
     */
    private function lockPending(ShiftChangeRequest $request): ShiftChangeRequest
    {
        $locked = ShiftChangeRequest::whereKey($request->id)->lockForUpdate()->firstOrFail();
        if (! $locked->isPending()) {
            throw ValidationException::withMessages(['request' => 'Pengajuan ini sudah diputuskan oleh orang lain.']);
        }

        return $locked;
    }

    /**
     * @return Collection<int, ScheduleSlot>
     */
    private function currentSlots(ShiftChangeRequest $request)
    {
        return ScheduleSlot::query()->with(['outletShift', 'outlet'])
            ->where('date', $request->date->toDateString())
            ->where('employee_id', $request->employee_id)
            ->get();
    }

    /**
     * Tempatkan karyawan di slot kosong shift yang diminta (outlet lininya, stasiunnya bila berstasiun),
     * utamakan outlet timnya.
     */
    private function takeEmptySlot(ShiftChangeRequest $request, Employee $employee): void
    {
        $slot = ScheduleSlot::query()->with('outletShift')
            ->where('date', $request->date->toDateString())
            ->whereNull('employee_id')
            ->whereHas('outlet', fn ($q) => $q->where('business_line_id', $employee->business_line_id))
            ->when($employee->station_id, fn ($q) => $q->where(fn ($q) => $q->whereNull('station_id')->orWhere('station_id', $employee->station_id)))
            ->forShiftName($request->requested_shift)
            ->get()
            ->sortBy(fn (ScheduleSlot $s) => TeamPriority::for($employee, $s->outlet_id) ?? 9)
            ->first();

        if (! $slot) {
            throw ValidationException::withMessages(['request' => "Tidak ada slot kosong untuk shift {$request->requested_shift} di tanggal itu. Kosongkan slot di grid Lihat Jadwal atau tolak pengajuan."]);
        }

        $slot->update(['employee_id' => $employee->id, 'status' => ScheduleSlotStatus::Filled, 'note' => 'Pindah shift (pengajuan disetujui)', 'adjusted_by' => self::ADJUSTED_BY]);
    }

    private function validatedSubstitute(int $employeeId, string $date, Employee $leaving): Employee
    {
        $substitute = Employee::active()->forLine($leaving->business_line_id)->findOrFail($employeeId);
        if (! $this->finder->isFree($substitute, $date)) {
            throw ValidationException::withMessages(['substitute_employee_id' => "{$substitute->code} sudah terjadwal di tanggal itu."]);
        }

        return $substitute;
    }
}
