<?php

namespace App\Services\Absensi;

use App\Enums\OvertimeStatus;
use App\Enums\UserRole;
use App\Models\AuditLog;
use App\Models\Employee;
use App\Models\OvertimeRequest;
use App\Models\PayrollPayment;
use App\Models\User;
use Illuminate\Validation\ValidationException;

/**
 * Lembur dadakan di lokasi (owner 17 Des 2026):
 * - Karyawan lini berstasiun / dengan absen pulang (Rubana, Tiada Tara) mencentang "Saya lembur" saat absen pulang, memilih
 *   owner/manajer yang menyuruh (ordererOptions) dan menulis alasan. Foto pulang tetap wajib seperti biasa.
 * - Menit lembur = jam absen pulang − jam selesai shift (termasuk lembur terjadwal di jadwal).
 * - Owner (admin) menyetujui (menit boleh dikurangi) atau menolak dengan catatan; manajer hanya melihat.
 * - Yang disetujui masuk gaji: menit × Setting upah lembur per jam (PayrollCalculator). Terkunci bila gaji sudah dibayar.
 */
class OvertimeReview
{
    /**
     * Owner (admin aktif) dan manajer aktif yang memegang lini karyawan ini.
     *
     * @return array<int, string> user id => "Nama (Owner/Manajer)"
     */
    public function ordererOptions(Employee $employee): array
    {
        return User::query()->where('is_active', true)->whereIn('role', [UserRole::Admin, UserRole::Manager])
            ->orderBy('role')->orderBy('name')->get()
            ->filter(fn (User $u) => $u->canViewBusinessLine((int) $employee->business_line_id))
            ->mapWithKeys(fn (User $u) => [$u->id => $u->name.' ('.($u->isAdmin() ? 'Owner' : 'Manajer').')'])
            ->all();
    }

    /**
     * @throws ValidationException
     */
    public function approve(OvertimeRequest $overtime, User $owner, int $minutes, ?string $note = null): void
    {
        if ($minutes < 1 || $minutes > $overtime->minutes) {
            $this->fail('Menit lembur yang disetujui harus 1–'.$overtime->minutes.' menit.');
        }
        $this->decide($overtime, $owner, OvertimeStatus::Approved, $minutes, $note);
    }

    /**
     * @throws ValidationException
     */
    public function reject(OvertimeRequest $overtime, User $owner, string $note): void
    {
        $this->decide($overtime, $owner, OvertimeStatus::Rejected, null, $note);
    }

    private function decide(OvertimeRequest $overtime, User $owner, OvertimeStatus $status, ?int $minutes, ?string $note): void
    {
        if (! $owner->isAdmin()) {
            $this->fail('Hanya owner yang bisa menyetujui lembur.');
        }
        if (PayrollPayment::covers($overtime->work_date, PayrollPayment::lineOfOutlet($overtime->outlet_id))) {
            $this->fail("Gaji tanggal {$overtime->work_date->format('d M Y')} sudah dibayar, lembur ini terkunci.");
        }

        $overtime->update([
            'status' => $status,
            'approved_minutes' => $minutes,
            'decided_by' => $owner->id,
            'decided_at' => now(),
            'decision_note' => $note,
        ]);
        AuditLog::record('overtime_'.$status->value, "overtime:{$overtime->id}",
            trim(($minutes ? OvertimeRequest::duration($minutes) : '').' '.$note));
    }

    /**
     * @throws ValidationException
     */
    private function fail(string $message): never
    {
        throw ValidationException::withMessages(['overtime' => $message]);
    }
}
