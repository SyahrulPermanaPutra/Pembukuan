<?php

namespace App\Models;

use App\Casts\DateOnly;
use App\Observers\BookkeepingEntryObserver;
use Illuminate\Database\Eloquent\Attributes\ObservedBy;
use Illuminate\Database\Eloquent\Builder;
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

    /** @var array<string, string> kolom pembayaran non-tunai => nama metode bayar di POS XenPOS */
    public const NON_CASH_FIELDS = ['qris' => 'QRIS', 'gofood' => 'GoFood', 'grabfood' => 'GrabFood', 'spfood' => 'ShopeeFood'];

    /**
     * Online food: nominal diambil dari POS (karyawan tidak mengisi bila outlet terhubung POS).
     * Manajer/admin hanya memberi catatan per aplikasi (kolom {field}_note) dari cek aplikasinya.
     *
     * @var array<string, string> kolom => nama metode bayar di POS XenPOS
     */
    public const ONLINE_FIELDS = ['gofood' => 'GoFood', 'grabfood' => 'GrabFood', 'spfood' => 'ShopeeFood'];

    /**
     * Bagian rekap yang dikrosscek manajer (cash + QRIS + online food). Tiap bagian punya kolom catatan {bagian}_note
     * untuk menulis selisih nominal (mis. uang cash yang diterima beda dari rekap karyawan). Selesai/tidaknya tinjauan manajer dicatat terpisah (manager_reviewed_at).
     *
     * @return array<string, string> bagian => label
     */
    public static function checkSections(): array
    {
        return ['cash' => 'Cash'] + self::NON_CASH_FIELDS;
    }

    /**
     * Catatan krosscek manajer yang terisi (selisih untuk dibaca owner).
     *
     * @return array<string, string> label bagian => catatan
     */
    public function managerNotes(): array
    {
        return collect(self::checkSections())
            ->mapWithKeys(fn (string $label, string $section) => [$label => $this->{"{$section}_note"}])
            ->filter(fn (?string $note) => filled($note))
            ->all();
    }

    protected $fillable = [
        'outlet_id', 'entry_date', 'outlet_shift_id', 'employee_id', 'start_time', 'end_time',
        'transaksi', 'cash', 'qris', 'gofood', 'grabfood', 'spfood', 'tf_pesanan',
        'created_by', 'submitted_by_employee_id', 'latitude', 'longitude', 'distance_m',
        'is_flagged', 'flag_reason', 'warning_reason', 'pos_synced_at', 'pos_transaction_count',
        'cash_note', 'qris_note', 'gofood_note', 'grabfood_note', 'spfood_note', 'physical_info', 'stock_summary',
    ];
    // manager_reviewed_by/at sengaja TIDAK fillable: hanya lewat BookkeepingCrossCheck.

    // 'selisih' sengaja TIDAK fillable: selalu dihitung server.
    protected function casts(): array
    {
        return [
            'entry_date' => DateOnly::class,
            'is_flagged' => 'boolean',
            'latitude' => 'float',
            'longitude' => 'float',
            'distance_m' => 'integer',
            'pos_synced_at' => 'datetime',
            'pos_transaction_count' => 'integer',
            'physical_info' => 'array',
            'stock_summary' => 'array',
            'manager_reviewed_at' => 'datetime',
        ];
    }

    /**
     * Gaji lini outlet rekap ini sudah dibayar untuk tanggalnya (rekap terkunci)?
     */
    public function isPayrollLocked(): bool
    {
        return PayrollPayment::covers($this->entry_date, PayrollPayment::lineOfOutlet($this->outlet_id));
    }

    protected static function booted(): void
    {
        // Rekap pada tanggal yang gajinya (lini outlet ini) sudah dibayar tidak boleh berubah.
        static::saving(fn (self $e) => PayrollPayment::ensureUnlocked(PayrollPayment::lineOfOutlet($e->outlet_id), $e->exists ? $e->getOriginal('entry_date') : null, $e->entry_date));
        static::deleting(fn (self $e) => PayrollPayment::ensureUnlocked(PayrollPayment::lineOfOutlet($e->getOriginal('outlet_id')), $e->getOriginal('entry_date')));

        static::saving(function (self $e) {
            // Transaksi diubah manual (mis. koreksi admin) → tidak lagi bersumber dari POS.
            if ($e->exists && $e->isDirty('transaksi') && ! $e->isDirty('pos_synced_at')) {
                $e->pos_synced_at = null;
                $e->pos_transaction_count = null;
            }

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

    public function checks(): HasMany
    {
        return $this->hasMany(BookkeepingCheck::class);
    }

    public function managerReviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'manager_reviewed_by');
    }

    /**
     * Rekap yang belum dinyatakan "Selesai ditinjau" oleh manajer.
     */
    public function scopeNotReviewed(Builder $query): Builder
    {
        return $query->whereNull('manager_reviewed_at');
    }

    public function isReviewed(): bool
    {
        return $this->manager_reviewed_at !== null;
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
