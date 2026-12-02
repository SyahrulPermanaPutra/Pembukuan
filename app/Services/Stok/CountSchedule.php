<?php

namespace App\Services\Stok;

use App\Models\Outlet;
use App\Models\StockCount;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;

/**
 * Jadwal stok opname mingguan. Opname dilakukan pada hari opname (default Jumat pagi);
 * bila terlewat, masih bisa disusulkan sampai `stok.count_grace_days` hari sesudahnya.
 */
class CountSchedule
{
    /**
     * Hari opname terakhir (hari ini bila hari ini hari opname).
     */
    public function lastCountDay(?CarbonInterface $today = null): CarbonImmutable
    {
        $weekday = (int) config('stok.count_weekday');
        $today = CarbonImmutable::parse(($today ?? today())->toDateString());

        return $today->dayOfWeekIso === $weekday ? $today : $today->previous($weekday % 7);
    }

    public function isCountDay(?CarbonInterface $today = null): bool
    {
        return ($today ?? today())->dayOfWeekIso === (int) config('stok.count_weekday');
    }

    /**
     * Outlet sudah opname untuk minggu ini (sejak hari opname terakhir).
     */
    public function isDone(Outlet|int $outlet, ?CarbonInterface $today = null): bool
    {
        $outletId = $outlet instanceof Outlet ? $outlet->id : $outlet;

        return StockCount::where('outlet_id', $outletId)
            ->where('count_date', '>=', $this->lastCountDay($today)->toDateString())->exists();
    }

    /**
     * Karyawan boleh opname hari ini: hari opname, atau masih dalam masa susulan dan belum opname.
     */
    public function isOpen(Outlet|int $outlet, ?CarbonInterface $today = null): bool
    {
        $today = CarbonImmutable::parse(($today ?? today())->toDateString());
        if ($this->isCountDay($today)) {
            return true;
        }

        return $this->lastCountDay($today)->diffInDays($today) <= (int) config('stok.count_grace_days')
            && ! $this->isDone($outlet, $today);
    }

    public function isCatchUp(?CarbonInterface $today = null): bool
    {
        return ! $this->isCountDay($today);
    }
}
