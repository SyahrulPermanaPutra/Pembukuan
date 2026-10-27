<?php

namespace App\Models;

use App\Casts\DateOnly;
use App\Observers\BookkeepingEntryObserver;
use Illuminate\Database\Eloquent\Attributes\ObservedBy;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Rekap pembukuan satu shift di satu outlet. Petugas yang bertugas (dikonfirmasi PIN)
 * ada di relasi participants — dasar perhitungan gaji per shift.
 */
#[ObservedBy(BookkeepingEntryObserver::class)]
class BookkeepingEntry extends Model
{
    /** Kolom nominal rupiah (bulat). Penerimaan = semua kecuali 'transaksi'. */
    public const MONEY_FIELDS = ['transaksi', 'cash', 'qris', 'gofood', 'grabfood', 'spfood', 'tf_pesanan'];

    /** @var array<string, string> kolom penerimaan => label */
    public const RECEIPT_FIELDS = [
        'cash' => 'Cash',
        'qris' => 'QRIS',
        'gofood' => 'GoFood',
        'grabfood' => 'GrabFood',
        'spfood' => 'ShopeeFood',
        'tf_pesanan' => 'TF pesanan',
    ];

    protected $fillable = [
        'outlet_id', 'entry_date', 'outlet_shift_id', 'employee_id', 'start_time', 'end_time',
        'transaksi', 'cash', 'qris', 'gofood', 'grabfood', 'spfood', 'tf_pesanan',
        'created_by', 'submitted_by_employee_id', 'latitude', 'longitude', 'distance_m',
        'is_flagged', 'flag_reason',
    ];

    // 'selisih' sengaja TIDAK fillable: selalu dihitung server.
    protected function casts(): array
    {
        return [
            'entry_date' => DateOnly::class,
            'is_flagged' => 'boolean',
            'latitude' => 'float',
            'longitude' => 'float',
            'distance_m' => 'integer',
        ];
    }

    protected static function booted(): void
    {
        // Rekap pada tanggal yang gajinya sudah dibayar tidak boleh berubah.
        static::saving(fn (self $e) => PayrollPayment::ensureUnlocked($e->exists ? $e->getOriginal('entry_date') : null, $e->entry_date));
        static::deleting(fn (self $e) => PayrollPayment::ensureUnlocked($e->getOriginal('entry_date')));

        static::saving(function (self $e) {
            // Rumus diturunkan dari contoh spreadsheet: total penerimaan - transaksi.
            // Konfirmasi ke owner, lalu sesuaikan di sini bila berbeda.
            $received = array_sum(array_map(fn (string $f) => (int) $e->{$f}, array_keys(self::RECEIPT_FIELDS)));
            $e->selisih = $received - (int) $e->transaksi;
        });
    }

    public function outlet(): BelongsTo
    {
        return $this->belongsTo(Outlet::class);
    }

    public function outletShift(): BelongsTo
    {
        return $this->belongsTo(OutletShift::class);
    }

    /**
     * Penanggung jawab rekap (petugas pertama yang mengonfirmasi).
     */
    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }

    public function participants(): HasMany
    {
        return $this->hasMany(BookkeepingEntryEmployee::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /**
     * Karyawan yang mengirim rekap dari portal (null = diisi admin dari panel atau data lama/import).
     */
    public function submitter(): BelongsTo
    {
        return $this->belongsTo(Employee::class, 'submitted_by_employee_id');
    }
}
