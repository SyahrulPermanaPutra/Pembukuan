<?php

namespace App\Filament\Resources\BookkeepingEntries\Pages;

use App\Filament\Resources\BookkeepingEntries\BookkeepingEntryResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListBookkeepingEntries extends ListRecords
{
    protected static string $resource = BookkeepingEntryResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make(),
        ];
    }
}
