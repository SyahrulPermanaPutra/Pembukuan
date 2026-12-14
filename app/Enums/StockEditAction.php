<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

/**
 * Cara PIC mengubah stok di luar pencatatan biasa.
 */
enum StockEditAction: string implements HasLabel
{
    case Adjusted = 'adjusted';
    case Cancelled = 'cancelled';

    public function getLabel(): string
    {
        return match ($this) {
            self::Adjusted => 'Atur stok',
            self::Cancelled => 'Batalkan catatan',
        };
    }
}
