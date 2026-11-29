<?php

namespace App\Models;

use App\Casts\DateOnly;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Validation\ValidationException;

/**
 * Bukti gaji yang sudah dibayar: snapshot per karyawan untuk satu rentang tanggal.
 * Selama ada pembayaran yang mencakup sebuah tanggal, rekap pembukuan tanggal itu terkunci.
 */
class PayrollPayment extends Model
{
    protected $fillable = [
        'employee_id', 'period_start', 'period_end', 'shift_count', 'shift_pay',
        'bonus_total', 'pic_allowance', 'late_deduction', 'adjustment_total', 'total', 'details', 'paid_at', 'paid_by',
    ];

    protected function casts(): array
    {
        return [
            'period_start' => DateOnly::class,
            'period_end' => DateOnly::class,
            'shift_count' => 'integer',
            'shift_pay' => 'integer',
            'bonus_total' => 'integer',
            'pic_allowance' => 'integer',
            'late_deduction' => 'integer',
            'adjustment_total' => 'integer',
            'total' => 'integer',
            'details' => 'array',
            'paid_at' => 'datetime',
        ];
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }

    public function payer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'paid_by');
    }

    public function scopeOverlapping(Builder $query, CarbonInterface|string $from, CarbonInterface|string $to): Builder
    {
        $from = is_string($from) ? $from : $from->toDateString();
        $to = is_string($to) ? $to : $to->toDateString();

        return $query->where('period_start', '<=', $to)->where('period_end', '>=', $from);
    }

    public static function covers(CarbonInterface|string|null $date): bool
    {
        if ($date === null || $date === '') {
            return false;
        }

        return static::query()->overlapping($date, $date)->exists();
    }

    /**
     * Tolak perubahan data gaji pada tanggal yang sudah dibayar.
     */
    public static function ensureUnlocked(CarbonInterface|string|null ...$dates): void
    {
        foreach ($dates as $date) {
            if (static::covers($date)) {
                $day = is_string($date) ? $date : $date->toDateString();
                throw ValidationException::withMessages([
                    'entry_date' => "Gaji untuk tanggal {$day} sudah dibayar, rekap tanggal ini terkunci.",
                ]);
            }
        }
    }

    /**
     * Tanggal terakhir yang sudah dibayar (null bila belum pernah ada pembayaran).
     */
    public static function lastPaidDate(): ?string
    {
        return static::query()->max('period_end');
    }
}
