<?php

namespace App\Services\Kasir;

use App\Models\BookkeepingEntry;
use App\Models\Outlet;
use App\Models\OutletShift;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;

/**
 * Menentukan status rekap tiap shift sebuah outlet pada waktu tertentu.
 * Tanggal kerja = tanggal shift dimulai, sehingga shift yang selesai lewat tengah malam
 * tetap tercatat di tanggal yang benar.
 *
 * Jendela normal : (selesai − jam buka rekap shift itu) s/d (selesai + recap_grace_minutes).
 *                  Jam buka rekap diatur per shift (Outlet → Shift), default recap_opens_before_end_minutes.
 * Susulan (late) : setelah itu s/d jam late_recap_until pada hari berikutnya; ditandai untuk ditinjau.
 */
class RecapShiftResolver
{
    public const RECAPPED = 'recapped';   // sudah direkap

    public const OPEN = 'open';           // bisa direkap sekarang

    public const LATE = 'late';           // bisa direkap sebagai susulan (ditinjau admin)

    public const UPCOMING = 'upcoming';   // belum dibuka

    public const CLOSED = 'closed';       // lewat batas susulan, hanya admin

    /**
     * Status rekap semua shift (wajib rekap) yang relevan sekarang: semua shift hari ini, ditambah
     * shift hari-hari sebelumnya yang sudah direkap hari ini atau masih bisa direkap (susulan).
     *
     * @return list<array{shift: OutletShift, date: string, starts_at: CarbonImmutable, ends_at: CarbonImmutable, opens_at: CarbonImmutable, closes_at: CarbonImmutable, late_closes_at: CarbonImmutable, status: string, late: bool, entry: ?BookkeepingEntry}>
     */
    public function shiftStatuses(Outlet $outlet, ?CarbonInterface $now = null): array
    {
        $now = CarbonImmutable::instance($now ?? now());
        $grace = (int) config('kasir.recap_grace_minutes');
        $workDates = [$now->subDays(2), $now->subDay(), $now];

        $shifts = $outlet->shifts()->where('requires_recap', true)->get();
        $entries = BookkeepingEntry::query()->with('submitter:id,code')
            ->where('outlet_id', $outlet->id)
            ->whereIn('entry_date', array_map(fn (CarbonImmutable $d) => $d->toDateString(), $workDates))
            ->get()
            ->keyBy(fn (BookkeepingEntry $e) => $e->entry_date->toDateString().'|'.$e->outlet_shift_id);

        $list = [];
        foreach ($workDates as $workDate) {
            $date = $workDate->toDateString();
            $isToday = $date === $now->toDateString();
            foreach ($shifts as $shift) {
                [$start, $end] = $shift->windowOn($workDate);
                // Jendela rekap: menjelang akhir shift (tidak lebih awal dari jam mulai) s/d masa tenggang.
                $opensAt = $end->subMinutes($shift->recapOpensBeforeEndMinutes())->max($start);
                $closesAt = $end->addMinutes($grace);
                $lateClosesAt = $this->lateClosesAt($shift, $workDate);
                $entry = $entries->get($date.'|'.$shift->id);

                $status = match (true) {
                    $entry !== null => self::RECAPPED,
                    $now->lt($opensAt) => self::UPCOMING,
                    $now->lte($closesAt) => self::OPEN,
                    $now->lte($lateClosesAt) => self::LATE,
                    default => self::CLOSED,
                };

                // Hari sebelumnya hanya ditampilkan bila masih bisa direkap atau baru direkap hari ini.
                $relevant = $isToday
                    || in_array($status, [self::OPEN, self::LATE], true)
                    || ($status === self::RECAPPED && $entry->created_at?->isSameDay($now))
                    || ($status === self::CLOSED && $now->lt($end->addDay()->endOfDay()));
                if (! $relevant) {
                    continue;
                }

                $list[] = [
                    'shift' => $shift, 'date' => $date, 'starts_at' => $start, 'ends_at' => $end,
                    'opens_at' => $opensAt, 'closes_at' => $closesAt, 'late_closes_at' => $lateClosesAt,
                    'status' => $status, 'late' => $status === self::LATE, 'entry' => $entry,
                ];
            }
        }

        usort($list, fn (array $a, array $b) => $a['starts_at'] <=> $b['starts_at']);

        return $list;
    }

    /**
     * Batas akhir rekap (termasuk susulan) satu shift pada tanggal kerja tertentu.
     */
    public function lateClosesAt(OutletShift $shift, CarbonInterface $workDate): CarbonImmutable
    {
        [, $end] = $shift->windowOn($workDate);
        $closesAt = $end->addMinutes((int) config('kasir.recap_grace_minutes'));
        $lateUntil = config('kasir.late_recap_until') ?: null;

        return $lateUntil ? $end->addDay()->setTimeFromTimeString($lateUntil)->max($closesAt) : $closesAt;
    }

    /**
     * Shift yang bisa direkap sekarang: masa rekap normal dulu (yang paling dulu selesai pertama),
     * susulan di belakang.
     *
     * @return list<array{shift: OutletShift, date: string, starts_at: CarbonImmutable, ends_at: CarbonImmutable, opens_at: CarbonImmutable, closes_at: CarbonImmutable, late_closes_at: CarbonImmutable, status: string, late: bool, entry: ?BookkeepingEntry}>
     */
    public function openShifts(Outlet $outlet, ?CarbonInterface $now = null): array
    {
        $open = array_values(array_filter(
            $this->shiftStatuses($outlet, $now),
            fn (array $s) => in_array($s['status'], [self::OPEN, self::LATE], true),
        ));
        usort($open, fn (array $a, array $b) => [$a['late'], $a['ends_at']] <=> [$b['late'], $b['ends_at']]);

        return $open;
    }

    /**
     * @return array{shift: OutletShift, date: string, starts_at: CarbonImmutable, ends_at: CarbonImmutable, opens_at: CarbonImmutable, closes_at: CarbonImmutable, late_closes_at: CarbonImmutable, status: string, late: bool, entry: ?BookkeepingEntry}|null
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
