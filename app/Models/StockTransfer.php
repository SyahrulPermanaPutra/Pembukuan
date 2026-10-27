<?php

namespace App\Models;

use App\Enums\StockTransferStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Perpindahan barang antar outlet: stok asal berkurang saat dikirim,
 * stok tujuan bertambah saat penerima mengonfirmasi.
 */
class StockTransfer extends Model
{
    protected $fillable = ['from_outlet_id', 'to_outlet_id', 'status', 'note', 'sent_by', 'sent_at', 'closed_by', 'closed_at'];

    protected function casts(): array
    {
        return [
            'status' => StockTransferStatus::class,
            'sent_at' => 'datetime',
            'closed_at' => 'datetime',
        ];
    }

    public function fromOutlet(): BelongsTo
    {
        return $this->belongsTo(Outlet::class, 'from_outlet_id');
    }

    public function toOutlet(): BelongsTo
    {
        return $this->belongsTo(Outlet::class, 'to_outlet_id');
    }

    public function sender(): BelongsTo
    {
        return $this->belongsTo(Employee::class, 'sent_by');
    }

    public function closer(): BelongsTo
    {
        return $this->belongsTo(Employee::class, 'closed_by');
    }

    public function items(): HasMany
    {
        return $this->hasMany(StockTransferItem::class);
    }

    public function isOpen(): bool
    {
        return $this->status === StockTransferStatus::Sent;
    }
}
