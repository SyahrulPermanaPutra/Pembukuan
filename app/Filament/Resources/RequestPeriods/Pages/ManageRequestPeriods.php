<?php

namespace App\Filament\Resources\RequestPeriods\Pages;

use App\Filament\Resources\RequestPeriods\RequestPeriodResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ManageRecords;

class ManageRequestPeriods extends ManageRecords
{
    protected static string $resource = RequestPeriodResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make()->mutateDataUsing(fn (array $data) => $data + ['updated_by' => auth()->id()]),
        ];
    }
}
