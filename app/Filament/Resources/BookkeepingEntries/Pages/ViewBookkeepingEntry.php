<?php

namespace App\Filament\Resources\BookkeepingEntries\Pages;

use App\Filament\Resources\BookkeepingEntries\Actions\CrossCheckAction;
use App\Filament\Resources\BookkeepingEntries\BookkeepingEntryResource;
use Filament\Resources\Pages\ViewRecord;

/**
 * Detail rekap (lihat saja): untuk manajer, dan untuk rekap yang terkunci karena gajinya sudah dibayar.
 * Manajer melakukan krosscek dari sini (centang, catatan selisih, selesai ditinjau).
 */
class ViewBookkeepingEntry extends ViewRecord
{
    protected static string $resource = BookkeepingEntryResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CrossCheckAction::make(),
        ];
    }
}
