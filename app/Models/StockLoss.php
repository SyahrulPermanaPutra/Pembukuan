<?php

namespace App\Models;

use App\Casts\DateOnly;
use App\Enums\StockLossType;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Laporan barang rusak (Spoiled) / terbuang (Wasted) di stasiun, dengan alasan & foto bukti.
 * Tidak mengubah stok gudang; dihitung sebagai pengurang saldo stasiun. Dibuat lewat StationLoss::report.
 */
class StockLoss extends Model
{
    protected $fillable = [
        'outlet_id', 'station_id', 'stock_item_id', 'employee_id', 'outlet_shift_id',
        'loss_date', 'type', 'quantity', 'reason', 'photo_path',
    ];

    protected function casts(): array
    {
        return [
            'loss_date' => DateOnly::class,
            'type' => StockLossType::class,
            'quantity' => 'float',
        ];
    }

    /**
     * Foto hanya bisa dibuka akun panel (lihat StockLossPhotoController).
     */
    public function photoUrl(): string
    {
        return route('stock-losses.photo', $this);
    }

    public function outlet(): BelongsTo
    {
        return $this->belongsTo(Outlet::class);
    }

    public function station(): BelongsTo
    {
        return $this->belongsTo(Station::class);
    }

    public function item(): BelongsTo
    {
        return $this->belongsTo(StockItem::class, 'stock_item_id');
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }

    public function outletShift(): BelongsTo
    {
        return $this->belongsTo(OutletShift::class);
    }
}
