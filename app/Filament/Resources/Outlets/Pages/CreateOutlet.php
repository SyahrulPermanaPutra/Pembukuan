<?php

namespace App\Filament\Resources\Outlets\Pages;

use App\Enums\ShiftFillMode;
use App\Enums\StandardShift;
use App\Filament\Resources\Outlets\OutletResource;
use Filament\Resources\Pages\CreateRecord;

class CreateOutlet extends CreateRecord
{
    protected static string $resource = OutletResource::class;

    /**
     * Outlet baru langsung punya shift Pagi & Sore standar (+ Middle bila dicentang).
     * Outlet lini berstasiun (cafe) dibuat tanpa shift: kodenya berbeda (OP, M1, CL, ...).
     */
    protected function afterCreate(): void
    {
        if ($this->record->businessLine->usesStations()) {
            return;
        }

        $shifts = [StandardShift::Pagi, StandardShift::Sore];
        if ($this->data['with_middle'] ?? false) {
            $shifts[] = StandardShift::Middle;
        }

        foreach ($shifts as $i => $shift) {
            $this->record->shifts()->create([
                'name' => $shift->value,
                'label' => $shift->label(),
                'start_time' => $shift->defaultStart(),
                'end_time' => $shift->defaultEnd(),
                'capacity' => $shift === StandardShift::Middle ? 1 : 2,
                'fill_mode' => $shift === StandardShift::Middle ? ShiftFillMode::AutoFlex : ShiftFillMode::Request,
                'requires_recap' => $shift !== StandardShift::Middle,
                'sort_order' => $i,
            ]);
        }
    }

    protected function getRedirectUrl(): string
    {
        return $this->getResource()::getUrl('edit', ['record' => $this->record]);
    }
}
