<?php

namespace App\Filament\Resources\LatePenaltyRules\Pages;

use App\Filament\Resources\LatePenaltyRules\LatePenaltyRuleResource;
use App\Models\AuditLog;
use App\Models\Setting;
use App\Support\PanelAccess;
use Carbon\Carbon;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Forms\Components\DatePicker;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ManageRecords;
use Filament\Support\Icons\Heroicon;

class ManageLatePenaltyRules extends ManageRecords
{
    protected static string $resource = LatePenaltyRuleResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('since')
                ->authorize(fn (): bool => PanelAccess::canWrite())
                ->label(fn () => Setting::lateFromAttendanceSince() ? 'Absen dihitung mulai '.Carbon::parse(Setting::lateFromAttendanceSince())->translatedFormat('d M Y') : 'Absen dihitung: semua')
                ->icon(Heroicon::OutlinedAdjustmentsHorizontal)
                ->color('gray')
                ->modalHeading('Absen aplikasi dihitung telat mulai')
                ->modalDescription('Potongan telat selalu mengurangi gaji dan tampil di slip karyawan. Berlaku untuk gaji yang belum ditandai dibayar.')
                ->fillForm(fn () => ['since' => Setting::lateFromAttendanceSince()])
                ->schema([
                    DatePicker::make('since')->label('Absen aplikasi dihitung mulai')
                        ->helperText('Telat dari absen aplikasi sebelum tanggal ini diabaikan (pakai "Telat (manual)" di Bonus & Potongan Lain). Kosongkan untuk menghitung semua.'),
                ])
                ->action(function (array $data) {
                    Setting::put(Setting::LATE_FROM_ATTENDANCE_SINCE, $data['since'] ?: null);
                    AuditLog::record('late_penalty_since', 'setting:'.Setting::LATE_FROM_ATTENDANCE_SINCE, $data['since'] ?: 'semua');
                    Notification::make()->title('Tanggal mulai disimpan')->success()->send();
                }),
            CreateAction::make(),
        ];
    }
}
