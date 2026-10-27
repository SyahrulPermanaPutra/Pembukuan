<?php

namespace App\Models;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;

/**
 * Jendela waktu karyawan boleh mengisi/mengubah request untuk satu bulan jadwal.
 * Di luar jendela, perubahan harus diajukan (ShiftChangeRequest) dan disetujui admin/PIC.
 */
class RequestPeriod extends Model
{
    protected $fillable = ['year', 'month', 'opens_at', 'closes_at', 'note', 'updated_by'];

    protected function casts(): array
    {
        return [
            'opens_at' => 'datetime',
            'closes_at' => 'datetime',
        ];
    }

    public static function forMonth(int $year, int $month): ?self
    {
        return static::firstWhere(['year' => $year, 'month' => $month]);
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
