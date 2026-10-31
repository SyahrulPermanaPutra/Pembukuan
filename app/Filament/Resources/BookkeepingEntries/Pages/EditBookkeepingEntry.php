<?php

namespace App\Filament\Resources\BookkeepingEntries\Pages;

use App\Filament\Resources\BookkeepingEntries\BookkeepingEntryResource;
use App\Models\BookkeepingEntry;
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
                $oldShiftId = (int) $record->outlet_shift_id;
                $record->update($data);
                $changed = array_keys($record->getChanges());

                if (array_intersect($changed, ['entry_date', 'outlet_id', 'outlet_shift_id']) !== []) {
                    $this->moveParticipants($record, $oldShiftId);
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

    /**
     * Pindahkan shift kerja petugas (dasar gaji) mengikuti rekap yang diedit.
     * Hanya petugas yang tercatat di shift rekap lama yang ikut pindah shift; petugas shift lain
     * (mis. Middle yang ikut rekap Pagi) tetap di shift-nya, hanya tanggalnya yang ikut berubah.
     */
    private function moveParticipants(BookkeepingEntry $entry, int $oldShiftId): void
    {
        $date = $entry->entry_date->toDateString();

        foreach ($entry->participants()->get() as $participant) {
            $shiftId = (int) $participant->outlet_shift_id === $oldShiftId ? $entry->outlet_shift_id : $participant->outlet_shift_id;
            $slotId = ScheduleSlot::query()
                ->where('outlet_shift_id', $shiftId)
                ->where('date', $date)
                ->where('employee_id', $participant->employee_id)
                ->value('id');

            $participant->update([
                'outlet_shift_id' => $shiftId,
                'work_date' => $date,
                'schedule_slot_id' => $slotId,
                'is_scheduled' => $slotId !== null,
            ]);
        }
    }
}
