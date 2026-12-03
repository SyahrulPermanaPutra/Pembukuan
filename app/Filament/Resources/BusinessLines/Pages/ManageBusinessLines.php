<?php

namespace App\Filament\Resources\BusinessLines\Pages;

use App\Filament\Resources\BusinessLines\BusinessLineResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ManageRecords;

class ManageBusinessLines extends ManageRecords
{
    protected static string $resource = BusinessLineResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make(),
        ];
    }
}
