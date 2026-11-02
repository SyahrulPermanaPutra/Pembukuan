<?php

namespace App\Filament\Resources\Employees\Actions;

use App\Models\AuditLog;
use App\Models\Employee;
use App\Rules\SecurePin;
use App\Services\Auth\EmployeePinVerifier;
use App\Support\PanelAccess;
use Filament\Actions\Action;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Support\Icons\Heroicon;

/**
 * Admin mengatur/mereset PIN karyawan secara langsung (mis. lupa PIN, atau
 * karyawan hasil import yang PIN lamanya tidak bisa dipindahkan).
 */
class SetPinAction
{
    public static function make(): Action
    {
        return Action::make('setPin')
            ->authorize(fn (): bool => PanelAccess::canWrite())
            ->label('Atur PIN')
            ->icon(Heroicon::OutlinedKey)
            ->modalDescription(fn (Employee $record): string => 'PIN baru langsung berlaku dan kunci login dibuka. Sampaikan PIN ke karyawan secara pribadi.'
                .($record->is_active ? '' : ' Perhatian: karyawan ini NONAKTIF, jadi tetap tidak bisa login sampai diaktifkan.'))
            ->schema([
                TextInput::make('pin')
                    ->label('PIN baru')
                    ->password()
                    ->revealable()
                    ->required()
                    ->rule(new SecurePin)
                    ->confirmed(),
                TextInput::make('pin_confirmation')->label('Ulangi PIN')->password()->required(),
            ])
            ->action(function (Employee $record, array $data, EmployeePinVerifier $verifier) {
                $record->forceFill(['pin' => $data['pin']])->save();
                $verifier->clearFailures($record);
                AuditLog::record('employee_pin_set', "employee:{$record->id}");
                Notification::make()->title("PIN {$record->code} diperbarui")->success()->send();
            });
    }
}
