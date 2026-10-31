<?php

namespace App\Filament\Resources\BookkeepingEntries\Pages;

use App\Filament\Resources\BookkeepingEntries\BookkeepingEntryResource;
use App\Models\BookkeepingEntry;
use App\Models\BookkeepingEntryEmployee;
use App\Models\PayrollPayment;
use App\Models\ScheduleSlot;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class EditBookkeepingEntry extends EditRecord
{
    protected static string $resource = BookkeepingEntryResource::class;

    protected function getHeaderActions(): array
    {
        return [
            DeleteAction::make()->hidden(fn () => PayrollPayment::covers($this->record->entry_date)),
        ];
    }

    /**
     * Simpan rekap sekaligus:
     *  - pindahkan shift kerja petugas (dasar gaji) bila tanggal/outlet/shift berubah,
     *  - hapus centang krosscek untuk bagian yang angkanya berubah agar manajer mengecek ulang.
     *
     * @param  BookkeepingEntry  $record
     * @param  array<string, mixed>  $data
     */
    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        try {
            return DB::transaction(function () use ($record, $data) {
                $record->update($data);
                $changed = array_keys($record->getChanges());

                if (array_intersect($changed, ['entry_date', 'outlet_id', 'outlet_shift_id']) !== []) {
                    $this->moveParticipants($record);
                }

                $changedSections = array_intersect($changed, array_keys(BookkeepingEntry::checkSections()));
                if ($changedSections !== []) {
                    $record->checks()->whereIn('section', $changedSections)->delete();
                }

                return $record;
            });
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages([
                'data.outlet_shift_id' => 'Ada petugas rekap ini yang sudah tercatat bekerja pada shift & tanggal tujuan.',
            ]);
        }
    }

    private function moveParticipants(BookkeepingEntry $entry): void
    {
        $slots = ScheduleSlot::query()
            ->where('outlet_shift_id', $entry->outlet_shift_id)
            ->where('date', $entry->entry_date->toDateString())
            ->whereNotNull('employee_id')
            ->pluck('id', 'employee_id');

        $entry->participants()->get()->each(fn (BookkeepingEntryEmployee $participant) => $participant->update([
            'outlet_shift_id' => $entry->outlet_shift_id,
            'work_date' => $entry->entry_date->toDateString(),
            'schedule_slot_id' => $slots[$participant->employee_id] ?? null,
            'is_scheduled' => isset($slots[$participant->employee_id]),
        ]));
    }
}
