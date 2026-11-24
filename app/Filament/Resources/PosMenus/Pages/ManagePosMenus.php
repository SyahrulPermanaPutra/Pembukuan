<?php

namespace App\Filament\Resources\PosMenus\Pages;

use App\Filament\Resources\PosMenus\PosMenuResource;
use App\Services\Stok\PosCatalog;
use App\Support\PanelAccess;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ManageRecords;

class ManagePosMenus extends ManageRecords
{
    protected static string $resource = PosMenuResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('refreshCatalog')
                ->label('Perbarui daftar menu')
                ->icon('heroicon-o-arrow-path')
                ->color('gray')
                ->authorize(fn (): bool => PanelAccess::canWrite())
                ->action(function (PosCatalog $catalog): void {
                    $known = $catalog->refresh();
                    Notification::make()->success()
                        ->title("Daftar diperbarui: {$known['menus']} menu, {$known['modifiers']} modifier.")
                        ->body('Diambil dari penjualan POS yang sudah tersinkron (otomatis tiap malam).')
                        ->send();
                }),
        ];
    }
}
