<?php

namespace App\Filament\Resources\BonusTiers\Pages;

use App\Filament\Resources\BonusTiers\BonusTierResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ManageRecords;

class ManageBonusTiers extends ManageRecords
{
    protected static string $resource = BonusTierResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make(),
        ];
    }
}
