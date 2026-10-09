<?php

namespace App\Filament\Resources\BookkeepingEntries\Pages;

use App\Filament\Resources\BookkeepingEntries\BookkeepingEntryResource;
use Filament\Resources\Pages\CreateRecord;

class CreateBookkeepingEntry extends CreateRecord
{
    protected static string $resource = BookkeepingEntryResource::class;
}
