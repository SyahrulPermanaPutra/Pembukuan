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
 * Gaji ditandai dibayar per lini bisnis (lini karyawan). Selama ada pembayaran lini X yang mencakup sebuah tanggal,
 * rekap pembukuan outlet lini X dan bonus/potongan karyawan lini X pada tanggal itu terkunci; lini lain tidak.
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

    /**
     * Pembayaran karyawan lini ini (null = semua lini).
     */
    public function scopeForLine(Builder $query, ?int $lineId): Builder
    {
        return $lineId === null ? $query : $query->whereIn('employee_id', Employee::query()->select('id')->where('business_line_id', $lineId));
    }

    /**
     * Tanggal ini sudah dibayar untuk lini ini? (null = lini mana pun)
     */
    public static function covers(CarbonInterface|string|null $date, ?int $lineId = null): bool
    {
        if ($date === null || $date === '') {
            return false;
        }

        return static::query()->overlapping($date, $date)->forLine($lineId)->exists();
    }

    /**
     * Tolak perubahan data gaji lini ini pada tanggal yang sudah dibayar.
     */
    public static function ensureUnlocked(?int $lineId, CarbonInterface|string|null ...$dates): void
    {
        foreach ($dates as $date) {
            if (static::covers($date, $lineId)) {
                $day = is_string($date) ? $date : $date->toDateString();
                throw ValidationException::withMessages([
                    'entry_date' => "Gaji untuk tanggal {$day} sudah dibayar, rekap tanggal ini terkunci.",
                ]);
            }
        }
    }

    /**
     * Lini bisnis pemilik outlet / karyawan (untuk kunci gaji per lini).
     */
    public static function lineOfOutlet(?int $outletId): ?int
    {
        return $outletId ? Outlet::query()->whereKey($outletId)->value('business_line_id') : null;
    }

    public static function lineOfEmployee(?int $employeeId): ?int
    {
        return $employeeId ? Employee::query()->whereKey($employeeId)->value('business_line_id') : null;
    }

    /**
     * Tanggal terakhir yang sudah dibayar (null bila belum pernah ada pembayaran).
     */
    public static function lastPaidDate(): ?string
    {
        return static::query()->max('period_end');
    }
}
