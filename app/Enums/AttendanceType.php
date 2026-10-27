<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

enum AttendanceType: string implements HasLabel
{
    case CheckIn = 'check_in';
    case CheckOut = 'check_out';

    public function label(): string
    {
        return match ($this) {
            self::CheckIn => 'Masuk',
            self::CheckOut => 'Pulang',
        };
    }

    public function getLabel(): string
    {
        return $this->label();
    }
}
