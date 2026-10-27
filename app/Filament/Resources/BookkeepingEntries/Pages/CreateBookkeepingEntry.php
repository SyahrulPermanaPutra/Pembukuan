<?php

namespace App\Filament\Resources\BookkeepingEntries\Pages;

use App\Filament\Resources\BookkeepingEntries\BookkeepingEntryResource;
use App\Models\ScheduleSlot;
use Filament\Resources\Pages\CreateRecord;

class CreateBookkeepingEntry extends CreateRecord
{
    protected static string $resource = BookkeepingEntryResource::class;

    protected function mutateFormDataBeforeCreate(array $data): array
    {
        $data['created_by'] = auth()->id();
        $data['employee_id'] = ($this->data['participant_ids'] ?? [])[0] ?? null;

        return $data;
    }

    /**
     * Petugas yang dipilih admin dicatat sebagai shift kerja (dasar gaji), dikaitkan ke slot jadwal bila ada.
     */
    protected function afterCreate(): void
    {
        $entry = $this->record;
        $slots = ScheduleSlot::query()
            ->where('outlet_shift_id', $entry->outlet_shift_id)
            ->where('date', $entry->entry_date->toDateString())
            ->whereNotNull('employee_id')
            ->pluck('id', 'employee_id');

        foreach ($this->data['participant_ids'] ?? [] as $employeeId) {
            $entry->participants()->create([
                'employee_id' => (int) $employeeId,
                'outlet_shift_id' => $entry->outlet_shift_id,
                'work_date' => $entry->entry_date->toDateString(),
                'schedule_slot_id' => $slots[$employeeId] ?? null,
                'is_scheduled' => isset($slots[$employeeId]),
            ]);
        }
    }
}
