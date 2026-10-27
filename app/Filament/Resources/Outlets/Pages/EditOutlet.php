<?php

namespace App\Filament\Resources\Outlets\Pages;

use App\Filament\Resources\Outlets\OutletResource;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;

class EditOutlet extends EditRecord
{
    protected static string $resource = OutletResource::class;

    protected function getHeaderActions(): array
    {
        return [
            // Outlet dengan pembukuan tidak bisa dihapus (FK restrict); nonaktifkan saja.
            DeleteAction::make()->hidden(fn () => $this->record->entries()->exists()),
        ];
    }
}
