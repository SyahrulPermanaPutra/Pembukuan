<?php

namespace App\Models;

use App\Casts\DateOnly;
use App\Enums\StockMovementType;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Satu baris buku stok. quantity bertanda: + menambah, − mengurangi saldo outlet.
 */
class StockMovement extends Model
{
    protected $fillable = [
        'outlet_id', 'stock_item_id', 'type', 'quantity', 'movement_date', 'outlet_shift_id',
        'employee_id', 'user_id', 'stock_transfer_id', 'stock_count_id', 'station_id', 'stock_request_id', 'note', 'is_automatic',
    ];

    protected function casts(): array
    {
        return [
            'is_automatic' => 'boolean',
            'type' => StockMovementType::class,
            'quantity' => 'float',
            'movement_date' => DateOnly::class,
        ];
    }

    public function outlet(): BelongsTo
    {
        return $this->belongsTo(Outlet::class);
    }

    public function item(): BelongsTo
    {
        return $this->belongsTo(StockItem::class, 'stock_item_id');
    }

    public function outletShift(): BelongsTo
    {
        return $this->belongsTo(OutletShift::class);
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function transfer(): BelongsTo
    {
        return $this->belongsTo(StockTransfer::class, 'stock_transfer_id');
    }

    public function station(): BelongsTo
    {
        return $this->belongsTo(Station::class);
    }

    public function stockRequest(): BelongsTo
    {
        return $this->belongsTo(StockRequest::class);
    }

    public function stockCount(): BelongsTo
    {
        return $this->belongsTo(StockCount::class);
    }

    public function actorLabel(): string
    {
        if ($this->is_automatic) {
            return 'POS (otomatis)';
        }

        return $this->employee?->code ?? $this->user?->username ?? '—';
    }
}
