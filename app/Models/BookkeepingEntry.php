<?php

namespace App\Models;

use App\Observers\BookkeepingEntryObserver;
use Illuminate\Database\Eloquent\Attributes\ObservedBy;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[ObservedBy(BookkeepingEntryObserver::class)]
class BookkeepingEntry extends Model
{
    protected $fillable = [
        'outlet_id', 'entry_date', 'shift', 'employee_id', 'start_time', 'end_time',
        'transaksi', 'cash', 'qris', 'gofood', 'grabfood', 'spfood', 'tf_pesanan',
        'created_by',
    ];

    // 'selisih' sengaja TIDAK fillable: selalu dihitung server.
    protected $casts = ['entry_date' => 'date'];

    protected static function booted(): void
    {
        static::saving(function (self $e) {
            // Rumus diturunkan dari contoh spreadsheet: total penerimaan - transaksi.
            // Konfirmasi ke owner, lalu sesuaikan di sini bila berbeda.
            $e->selisih = ($e->cash + $e->qris + $e->gofood + $e->grabfood + $e->spfood + $e->tf_pesanan)
                - $e->transaksi;
        });
    }

    public function outlet(): BelongsTo
    {
        return $this->belongsTo(Outlet::class);
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }
}
