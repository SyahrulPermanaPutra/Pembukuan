<?php

namespace App\Filament\Resources\OvertimeRequests\Pages;

use App\Filament\Concerns\OutletDateScope;
use App\Filament\Resources\OvertimeRequests\OvertimeRequestResource;
use App\Models\AuditLog;
use App\Models\Setting;
use App\Support\PanelAccess;
use Filament\Actions\Action;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ListRecords;
use Filament\Support\Icons\Heroicon;

/**
 * Lembur dadakan per outlet & bulan/tanggal; yang menunggu persetujuan dibuka lebih dulu.
 */
class ListOvertimeRequests extends ListRecords
{
    use OutletDateScope;

    protected static string $resource = OvertimeRequestResource::class;

    protected string $dateColumn = 'work_date';

    public function mount(): void
    {
        $this->openPending(OvertimeRequestResource::getEloquentQuery()->pending());
        parent::mount();
    }

    protected function getHeaderActions(): array
    {
        return [
            // Upah lembur berlaku untuk semua lini; Rp0 sampai owner menentukan nominalnya.
            Action::make('rate')
                ->authorize(fn (): bool => PanelAccess::isOwner())
                ->label(fn () => 'Upah lembur Rp'.number_format(Setting::overtimeRatePerHour(), 0, ',', '.').'/jam')
                ->icon(Heroicon::OutlinedBanknotes)
                ->color('gray')
                ->modalHeading('Upah lembur per jam')
                ->modalDescription('Lembur yang disetujui dibayar per menit: menit × upah per jam ÷ 60. Berlaku untuk gaji yang belum ditandai dibayar.')
                ->fillForm(fn () => ['rate' => Setting::overtimeRatePerHour()])
                ->schema([
                    TextInput::make('rate')->label('Upah lembur per jam (Rp)')->integer()->minValue(0)->required(),
                ])
                ->action(function (array $data) {
                    Setting::put(Setting::OVERTIME_RATE_PER_HOUR, (string) (int) $data['rate']);
                    AuditLog::record('overtime_rate', 'setting:'.Setting::OVERTIME_RATE_PER_HOUR, (string) (int) $data['rate']);
                    Notification::make()->title('Upah lembur disimpan')->success()->send();
                }),
        ];
    }
}
