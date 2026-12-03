<?php

namespace App\Models;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Jendela waktu karyawan boleh mengisi/mengubah request untuk satu bulan jadwal (per lini bisnis).
 * Di luar jendela, perubahan harus diajukan (ShiftChangeRequest) dan disetujui admin.
 */
class RequestPeriod extends Model
{
    protected $fillable = ['business_line_id', 'year', 'month', 'opens_at', 'closes_at', 'note', 'updated_by'];

    protected function casts(): array
    {
        return [
            'opens_at' => 'datetime',
            'closes_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (RequestPeriod $period) {
            $period->business_line_id ??= BusinessLine::defaultId();
        });
    }

    public static function forMonth(int $year, int $month, BusinessLine|int|null $line = null): ?self
    {
        return static::firstWhere(['business_line_id' => self::lineId($line), 'year' => $year, 'month' => $month]);
    }

    public static function lineId(BusinessLine|int|null $line): int
    {
        return $line instanceof BusinessLine ? $line->id : ($line ?? BusinessLine::defaultId());
    }

    public function businessLine(): BelongsTo
    {
        return $this->belongsTo(BusinessLine::class);
    }

    public function isOpenAt(CarbonInterface $time): bool
    {
        return $time->gte($this->opens_at) && $time->lt($this->closes_at);
    }

    public function statusLabel(?CarbonInterface $time = null): string
    {
        $time ??= now();

        return match (true) {
            $time->lt($this->opens_at) => 'Belum dibuka',
            $this->isOpenAt($time) => 'Dibuka',
            default => 'Ditutup',
        };
    }
}
