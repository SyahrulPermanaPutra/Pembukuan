<?php

namespace App\Filament\Resources\LatePenaltyRules\Pages;

use App\Filament\Resources\LatePenaltyRules\LatePenaltyRuleResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ManageRecords;

class ManageLatePenaltyRules extends ManageRecords
{
    protected static string $resource = LatePenaltyRuleResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make(),
        ];
    }
}
