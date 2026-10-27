<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

enum ShiftFillMode: string implements HasLabel
{
    /** Diisi dari request karyawan (pagi/sore standar). */
    case Request = 'request';

    /** Diisi otomatis dari karyawan yang free hari itu (mis. shift middle). */
    case AutoFlex = 'auto_flex';

    public function label(): string
    {
        return match ($this) {
            self::Request => 'Dari request karyawan',
            self::AutoFlex => 'Otomatis dari karyawan free',
        };
    }

    public function getLabel(): string
    {
        return $this->label();
    }
}
