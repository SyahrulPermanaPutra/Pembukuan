<?php

namespace App\Filament\Resources\LatePenaltyRules\Pages;

use App\Filament\Resources\LatePenaltyRules\LatePenaltyRuleResource;
use App\Models\AuditLog;
use App\Models\Setting;
use App\Support\PanelAccess;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Forms\Components\Radio;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ManageRecords;
use Filament\Support\Icons\Heroicon;

class ManageLatePenaltyRules extends ManageRecords
{
    protected static string $resource = LatePenaltyRuleResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('mode')
                ->authorize(fn (): bool => PanelAccess::canWrite())
                ->label(fn () => Setting::latePenaltyDeducts() ? 'Mode: potong gaji' : 'Mode: hanya informasi')
                ->icon(Heroicon::OutlinedAdjustmentsHorizontal)
                ->color(fn () => Setting::latePenaltyDeducts() ? 'danger' : 'gray')
                ->modalHeading('Cara memakai potongan telat')
                ->modalDescription('Berlaku untuk gaji yang belum ditandai dibayar. Gaji yang sudah dibayar tidak berubah.')
                ->fillForm(fn () => ['deducts' => Setting::latePenaltyDeducts() ? '1' : '0'])
                ->schema([
                    Radio::make('deducts')->label('Potongan telat')->required()->options([
                        '0' => 'Hanya informasi: tampil di rekap gaji & slip, tidak mengurangi gaji',
                        '1' => 'Potong gaji: mengurangi total gaji di rekap & slip',
                    ]),
                ])
                ->action(function (array $data) {
                    Setting::put(Setting::LATE_PENALTY_DEDUCTS, $data['deducts'] === '1' ? '1' : '0');
                    AuditLog::record('late_penalty_mode', 'setting:'.Setting::LATE_PENALTY_DEDUCTS, $data['deducts'] === '1' ? 'potong gaji' : 'hanya informasi');
                    Notification::make()->title('Cara potongan telat disimpan')->success()->send();
                }),
            CreateAction::make(),
        ];
    }
}
