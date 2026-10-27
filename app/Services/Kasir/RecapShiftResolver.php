<?php

namespace App\Services\Kasir;

use App\Models\BookkeepingEntry;
use App\Models\Outlet;
use App\Models\OutletShift;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;

/**
 * Menentukan shift mana yang boleh direkap sebuah outlet "sekarang".
 * Tanggal kerja = tanggal shift dimulai, sehingga shift yang selesai lewat tengah malam
 * tetap tercatat di tanggal yang benar.
 *
 * Jendela normal : (selesai − recap_opens_before_end_minutes) s/d (selesai + recap_grace_minutes).
 * Susulan (late) : setelah itu s/d jam late_recap_until pada hari berikutnya; ditandai untuk ditinjau.
 */
class RecapShiftResolver
{
    /**
     * Shift yang jendela rekapnya mencakup waktu ini dan belum direkap.
     *
     * @return list<array{shift: OutletShift, date: string, starts_at: CarbonImmutable, ends_at: CarbonImmutable, late: bool}>
     */
    public function openShifts(Outlet $outlet, ?CarbonInterface $now = null): array
    {
        $now = CarbonImmutable::instance($now ?? now());
        $grace = (int) config('kasir.recap_grace_minutes');
        $opensBefore = (int) config('kasir.recap_opens_before_end_minutes');
        $lateUntil = config('kasir.late_recap_until') ?: null;
        $workDates = [$now->subDays(2), $now->subDay(), $now];

        $shifts = $outlet->shifts()->where('requires_recap', true)->get();
        $recapped = BookkeepingEntry::query()
            ->where('outlet_id', $outlet->id)
            ->whereIn('entry_date', array_map(fn (CarbonImmutable $d) => $d->toDateString(), $workDates))
            ->get(['entry_date', 'outlet_shift_id'])
            ->mapWithKeys(fn (BookkeepingEntry $e) => [$e->entry_date->toDateString().'|'.$e->outlet_shift_id => true]);

        $open = [];
        foreach ($workDates as $workDate) {
            foreach ($shifts as $shift) {
                [$start, $end] = $shift->windowOn($workDate);
                $date = $workDate->toDateString();
                // Jendela rekap: menjelang akhir shift (tidak lebih awal dari jam mulai) s/d masa tenggang.
                $opensAt = $end->subMinutes($opensBefore)->max($start);
                $closesAt = $end->addMinutes($grace);
                $lateClosesAt = $lateUntil ? $end->addDay()->setTimeFromTimeString($lateUntil)->max($closesAt) : $closesAt;
                if ($now->gte($opensAt) && $now->lte($lateClosesAt) && ! $recapped->has($date.'|'.$shift->id)) {
                    $open[] = ['shift' => $shift, 'date' => $date, 'starts_at' => $start, 'ends_at' => $end, 'late' => $now->gt($closesAt)];
                }
            }
        }

        // Shift dalam masa rekap normal dulu (yang paling dulu selesai pertama), susulan di belakang.
        usort($open, fn (array $a, array $b) => [$a['late'], $a['ends_at']] <=> [$b['late'], $b['ends_at']]);

        return $open;
    }

    /**
     * @return array{shift: OutletShift, date: string, starts_at: CarbonImmutable, ends_at: CarbonImmutable, late: bool}|null
     */
    public function find(Outlet $outlet, int $outletShiftId, string $date, ?CarbonInterface $now = null): ?array
    {
        foreach ($this->openShifts($outlet, $now) as $open) {
            if ($open['shift']->id === $outletShiftId && $open['date'] === $date) {
                return $open;
            }
        }

        return null;
    }
}
