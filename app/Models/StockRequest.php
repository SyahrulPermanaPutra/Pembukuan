<?php

namespace App\Models;

use App\Casts\DateOnly;
use App\Enums\StockRequestStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Permintaan barang satu karyawan stasiun ke gudang outletnya (lini berstasiun). Pengaju = penerima barang.
 * Tiap pengajuan terpisah walau barang & shift sama, agar gudang tahu mana yang sudah diberikan.
 * Diserahkan lewat StationSupply::handOver (stok gudang berkurang sebanyak quantity_given).
 */
class StockRequest extends Model
{
    protected $fillable = [
        'outlet_id', 'station_id', 'employee_id', 'outlet_shift_id', 'request_date', 'status', 'note',
        'handed_by', 'handed_at', 'cancelled_at',
    ];

    protected function casts(): array
    {
        return [
            'request_date' => DateOnly::class,
            'status' => StockRequestStatus::class,
            'handed_at' => 'datetime',
            'cancelled_at' => 'datetime',
        ];
    }

    public function isOpen(): bool
    {
        return $this->status === StockRequestStatus::Prepared;
    }

    public function outlet(): BelongsTo
    {
        return $this->belongsTo(Outlet::class);
    }

    public function station(): BelongsTo
    {
        return $this->belongsTo(Station::class);
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }

    public function outletShift(): BelongsTo
    {
        return $this->belongsTo(OutletShift::class);
    }

    public function handler(): BelongsTo
    {
        return $this->belongsTo(User::class, 'handed_by');
    }

    public function items(): HasMany
    {
        return $this->hasMany(StockRequestItem::class);
    }
}
