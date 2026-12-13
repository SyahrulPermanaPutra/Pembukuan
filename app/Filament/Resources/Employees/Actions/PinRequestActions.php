<?php

namespace App\Filament\Resources\Employees\Actions;

use App\Enums\PinRequestStatus;
use App\Models\AuditLog;
use App\Models\Employee;
use App\Models\PinChangeRequest;
use App\Services\Auth\EmployeePinVerifier;
use App\Support\PanelAccess;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Facades\DB;

/**
 * Pengajuan ganti PIN dari portal karyawan, diputuskan langsung di daftar Karyawan
 * (badge "Minta ganti PIN" + aksi Setujui / Tolak). Dulu menu terpisah "Approval PIN".
 */
class PinRequestActions
{
    public static function pending(Employee $employee): ?PinChangeRequest
    {
        return $employee->pinChangeRequests()->where('status', PinRequestStatus::Pending)->latest()->first();
    }

    public static function approve(): Action
    {
        return Action::make('approvePin')
            ->authorize(fn (): bool => PanelAccess::canWrite())
            ->label('Setujui PIN baru')
            ->color('success')
            ->icon(Heroicon::OutlinedShieldCheck)
            ->visible(fn (Employee $record): bool => (bool) $record->pin_request_pending)
            ->requiresConfirmation()
            ->modalDescription('PIN yang diajukan karyawan dari Profil portal langsung berlaku.')
            ->action(fn (Employee $record) => ($request = self::pending($record)) ? self::decide($request, PinRequestStatus::Approved) : null);
    }

    public static function reject(): Action
    {
        return Action::make('rejectPin')
            ->authorize(fn (): bool => PanelAccess::canWrite())
            ->label('Tolak PIN baru')
            ->color('danger')
            ->icon(Heroicon::OutlinedXCircle)
            ->visible(fn (Employee $record): bool => (bool) $record->pin_request_pending)
            ->requiresConfirmation()
            ->action(fn (Employee $record) => ($request = self::pending($record)) ? self::decide($request, PinRequestStatus::Rejected) : null);
    }

    public static function decide(PinChangeRequest $request, PinRequestStatus $decision): void
    {
        // Karyawan nonaktif tetap ditolak saat login meski PIN-nya sudah diganti; jangan biarkan admin mengira masalah selesai.
        if ($decision === PinRequestStatus::Approved && ! $request->employee->is_active) {
            Notification::make()
                ->title("{$request->employee->code} sedang nonaktif")
                ->body('Aktifkan karyawan dulu di menu Karyawan, lalu setujui pengajuan ini.')
                ->danger()
                ->send();

            return;
        }

        $decided = DB::transaction(function () use ($request, $decision): bool {
            // Kunci & cek ulang agar dua admin yang memutuskan bersamaan tidak memprosesnya dua kali.
            $locked = PinChangeRequest::whereKey($request->id)->lockForUpdate()->firstOrFail();
            if ($locked->status !== PinRequestStatus::Pending) {
                return false;
            }
            if ($decision === PinRequestStatus::Approved) {
                $locked->employee->forceFill(['pin' => $locked->new_pin_hash])->save();
                app(EmployeePinVerifier::class)->clearFailures($locked->employee);
            }
            $locked->update(['status' => $decision, 'decided_at' => now(), 'decided_by' => auth()->id()]);

            return true;
        });
        if (! $decided) {
            Notification::make()->title('Pengajuan ini sudah diputuskan')->warning()->send();

            return;
        }

        AuditLog::record($decision === PinRequestStatus::Approved ? 'pin_change_approved' : 'pin_change_rejected', "employee:{$request->employee_id}");
        Notification::make()
            ->title($decision === PinRequestStatus::Approved ? "PIN {$request->employee->code} diperbarui" : 'Pengajuan ditolak')
            ->success()
            ->send();
    }
}
