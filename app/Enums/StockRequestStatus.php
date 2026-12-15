<?php

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

/**
 * Status permintaan barang stasiun. Diajukan karyawan = langsung Disiapkan di gudang; saat gudang
 * mencentang penyerahan jadi Diterima (semua sesuai), Diterima Sebagian (ada yang kurang), atau Kosong (tidak ada yang diberikan).
 */
enum StockRequestStatus: string implements HasColor, HasLabel
{
    case Prepared = 'prepared';
    case Received = 'received';
    case Partial = 'partial';
    case Empty = 'empty';
    case Cancelled = 'cancelled';

    public function label(): string
    {
        return match ($this) {
            self::Prepared => 'Disiapkan',
            self::Received => 'Diterima',
            self::Partial => 'Diterima Sebagian',
            self::Empty => 'Kosong',
            self::Cancelled => 'Dibatalkan',
        };
    }

    public function color(): string
    {
        return match ($this) {
            self::Prepared => 'info',
            self::Received => 'success',
            self::Partial => 'warning',
            self::Empty => 'danger',
            self::Cancelled => 'gray',
        };
    }

    /**
     * Kelas badge di portal karyawan.
     */
    public function badge(): string
    {
        return match ($this) {
            self::Prepared => 'badge',
            self::Received => 'badge badge-ok',
            self::Partial => 'badge badge-warn',
            self::Empty => 'badge badge-danger',
            self::Cancelled => 'badge badge-muted',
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
