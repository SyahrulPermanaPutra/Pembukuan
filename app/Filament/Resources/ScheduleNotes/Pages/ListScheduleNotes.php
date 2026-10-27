<?php

namespace App\Filament\Resources\ScheduleNotes\Pages;

use App\Filament\Resources\ScheduleNotes\ScheduleNoteResource;
use Filament\Resources\Pages\ListRecords;

class ListScheduleNotes extends ListRecords
{
    protected static string $resource = ScheduleNoteResource::class;
}
