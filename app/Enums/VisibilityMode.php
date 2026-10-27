<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

/**
 * Seberapa banyak jadwal sebuah bulan yang boleh dilihat karyawan.
 */
enum VisibilityMode: string implements HasLabel
{
    case Full = 'full';
    case Range = 'range';
    case Hidden = 'hidden';

    public function label(): string
    {
        return match ($this) {
            self::Full => 'Seluruh bulan terlihat',
            self::Range => 'Hanya rentang tanggal tertentu',
            self::Hidden => 'Disembunyikan',
        };
    }

    public function getLabel(): string
    {
        return $this->label();
    }
}
