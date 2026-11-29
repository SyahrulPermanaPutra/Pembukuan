<?php

namespace App\Models;

use App\Casts\DateOnly;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Bonus / potongan manual per karyawan (mis. bonus performa dari owner, kasbon).
 * Masuk ke gaji periode yang memuat `date`. Tanggal yang sudah dibayar terkunci.
 */
class PayrollAdjustment extends Model
{
    public const BONUS = 'bonus';

    public const DEDUCTION = 'deduction';

    public const TYPES = [self::BONUS => 'Bonus', self::DEDUCTION => 'Potongan'];

    protected $fillable = ['employee_id', 'date', 'type', 'amount', 'note', 'created_by'];

    protected function casts(): array
    {
        return [
            'date' => DateOnly::class,
            'amount' => 'integer',
        ];
    }

    protected static function booted(): void
    {
        // Penyesuaian pada tanggal yang gajinya sudah dibayar tidak boleh berubah.
        static::saving(fn (self $a) => PayrollPayment::ensureUnlocked($a->exists ? $a->getOriginal('date') : null, $a->date));
        static::deleting(fn (self $a) => PayrollPayment::ensureUnlocked($a->getOriginal('date')));
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /**
     * Nominal bertanda: bonus positif, potongan negatif.
     */
    public function signedAmount(): int
    {
        return $this->type === self::DEDUCTION ? -$this->amount : $this->amount;
    }
}
