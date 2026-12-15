<?php

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

/**
 * Jenis laporan barang hilang di stasiun.
 */
enum StockLossType: string implements HasColor, HasLabel
{
    case Spoiled = 'spoiled'; // kesalahan orang: jatuh, tumpah, salah buat/resep
    case Wasted = 'wasted';   // terlalu lama disimpan: basi, kedaluwarsa, berubah warna/rasa

    public function label(): string
    {
        return match ($this) {
            self::Spoiled => 'Spoiled',
            self::Wasted => 'Wasted',
        };
    }

    public function description(): string
    {
        return match ($this) {
            self::Spoiled => 'Kesalahan orang: jatuh, tumpah, salah buat/resep',
            self::Wasted => 'Terlalu lama disimpan: basi, kedaluwarsa, berubah warna/rasa',
        };
    }

    public function color(): string
    {
        return match ($this) {
            self::Spoiled => 'danger',
            self::Wasted => 'warning',
        };
    }

    public function getLabel(): string
    {
        return $this->label();
    }

    public function getColor(): string
    {
        return $this->color();
    }
}
