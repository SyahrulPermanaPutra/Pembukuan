<?php

namespace App\Filament\Resources\BookkeepingEntries\Pages;

use App\Filament\Resources\BookkeepingEntries\BookkeepingEntryResource;
use App\Models\PayrollPayment;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;

class EditBookkeepingEntry extends EditRecord
{
    protected static string $resource = BookkeepingEntryResource::class;

    protected function getHeaderActions(): array
    {
        return [
            DeleteAction::make()->hidden(fn () => PayrollPayment::covers($this->record->entry_date)),
        ];
    }
}
