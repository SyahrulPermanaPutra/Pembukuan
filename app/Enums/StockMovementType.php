<?php

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

/**
 * Jenis pergerakan stok. Jumlah pada stock_movements bertanda (+ masuk, − keluar).
 */
enum StockMovementType: string implements HasColor, HasLabel
{
    case In = 'in';
    case Usage = 'usage';
    case TransferOut = 'transfer_out';
    case TransferIn = 'transfer_in';
    case Count = 'count';
    case Adjustment = 'adjustment';
    case Waste = 'waste'; // rusak/busuk/menyusut karena penyimpanan, dicatat petugas dari form rekap
    case Issue = 'issue'; // keluar dari gudang ke stasiun (permintaan barang, lini berstasiun)

    public function label(): string
    {
        return match ($this) {
            self::Issue => 'Ke stasiun',
            self::In => 'Barang masuk',
            self::Usage => 'Pemakaian',
            self::Waste => 'Rusak/Susut',
            self::TransferOut => 'Transfer keluar',
            self::TransferIn => 'Transfer masuk',
            self::Count => 'Selisih opname',
            self::Adjustment => 'Penyesuaian',
        };
    }

    public function color(): string
    {
        return match ($this) {
            self::In, self::TransferIn => 'success',
            self::Usage => 'info',
            self::TransferOut, self::Issue => 'warning',
            self::Count, self::Waste => 'danger',
            self::Adjustment => 'gray',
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
