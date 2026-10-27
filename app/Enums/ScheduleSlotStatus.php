<?php

namespace App\Enums;

enum ScheduleSlotStatus: string
{
    case Filled = 'filled';
    case Empty = 'empty';
}
