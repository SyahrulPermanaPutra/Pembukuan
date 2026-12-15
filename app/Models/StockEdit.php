<?php

namespace App\Models;

use App\Enums\StockEditAction;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Satu edit stok oleh PIC (atau staff gudang = manajer di lini berstasiun), ditampilkan ke admin sampai ditandai ditinjau. Hanya dibuat oleh StockLedger;
 * tetap tersimpan walau catatan stoknya sudah dihapus (batal).
 */
class StockEdit extends Model
{
    protected $fillable = ['outlet_id', 'stock_item_id', 'employee_id', 'user_id', 'action', 'quantity_before', 'quantity_after', 'reason'];

    protected function casts(): array
    {
        return [
            'action' => StockEditAction::class,
            'quantity_before' => 'float',
            'quantity_after' => 'float',
            'reviewed_at' => 'datetime',
        ];
    }

    public function scopeNotReviewed(Builder $query): Builder
    {
        return $query->whereNull('reviewed_at');
    }

    public function difference(): float
    {
        return round($this->quantity_after - $this->quantity_before, 2);
    }

    public function markReviewed(User $admin): void
    {
        if ($this->reviewed_at !== null) {
            return;
        }
        $this->forceFill(['reviewed_by' => $admin->id, 'reviewed_at' => now()])->save();
        AuditLog::record('stock_edit_reviewed', "stock_edit:{$this->id}");
    }

    public function outlet(): BelongsTo
    {
        return $this->belongsTo(Outlet::class);
    }

    public function item(): BelongsTo
    {
        return $this->belongsTo(StockItem::class, 'stock_item_id');
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }

    /**
     * Staff gudang (akun manajer) yang mengoreksi stok di lini berstasiun; null = edit oleh PIC (employee).
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * Nama yang mengedit: PIC (karyawan) atau staff gudang (akun panel).
     */
    public function editorName(): string
    {
        return $this->employee?->name ?? $this->user?->name ?? '—';
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }
}
