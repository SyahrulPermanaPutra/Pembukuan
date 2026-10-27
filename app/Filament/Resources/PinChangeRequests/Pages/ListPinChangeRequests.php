<?php

namespace App\Filament\Resources\PinChangeRequests\Pages;

use App\Filament\Resources\PinChangeRequests\PinChangeRequestResource;
use Filament\Resources\Pages\ListRecords;

class ListPinChangeRequests extends ListRecords
{
    protected static string $resource = PinChangeRequestResource::class;
}
