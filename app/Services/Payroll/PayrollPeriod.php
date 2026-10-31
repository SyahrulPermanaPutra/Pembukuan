<?php

namespace App\Services\Payroll;

use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;

/**
 * Periode gaji berdasarkan tanggal tutup buku (config payroll.cutoff_day).
 * Contoh tutup tanggal 28: gaji November = 29 Okt – 28 Nov.
 * Sebelum payroll.first_period_start periode masih per bulan kalender; periode yang
 * melewati tanggal itu dimulai dari tanggal itu (mis. masa transisi 1 – 28 Okt).
 */
final class PayrollPeriod
{
    /**
     * Periode gaji bulan tertentu (berakhir pada tanggal tutup buku di bulan itu).
     *
     * @return array{0: CarbonImmutable, 1: CarbonImmutable}
     */
    public static function forMonth(int $year, int $month): array
    {
        $monthStart = CarbonImmutable::create($year, $month, 1)->startOfDay();
        $end = self::cutoffIn($monthStart);
        $firstStart = self::firstPeriodStart();

        if ($firstStart !== null && $end->lessThan($firstStart)) {
            return [$monthStart, $monthStart->endOfMonth()->startOfDay()];
        }

        $start = self::cutoffIn($monthStart->subMonthNoOverflow())->addDay();
        if ($firstStart !== null && $start->lessThan($firstStart)) {
            $start = $firstStart;
        }

        return [$start, $end];
    }

    /**
     * Periode gaji yang memuat tanggal tertentu.
     *
     * @return array{0: CarbonImmutable, 1: CarbonImmutable}
     */
    public static function containing(CarbonInterface $date): array
    {
        $date = CarbonImmutable::instance($date)->startOfDay();
        [$start, $end] = self::forMonth($date->year, $date->month);

        if ($date->greaterThan($end)) {
            $next = $date->startOfMonth()->addMonthNoOverflow();

            return self::forMonth($next->year, $next->month);
        }

        return [$start, $end];
    }

    /**
     * Periode sebelum periode yang memuat tanggal tertentu.
     *
     * @return array{0: CarbonImmutable, 1: CarbonImmutable}
     */
    public static function before(CarbonInterface $date, int $periodsAgo = 1): array
    {
        [$start, $end] = self::containing($date);
        for ($i = 0; $i < $periodsAgo; $i++) {
            [$start, $end] = self::containing($start->subDay());
        }

        return [$start, $end];
    }

    public static function cutoffDay(): int
    {
        return min(max((int) config('payroll.cutoff_day', 28), 1), 31);
    }

    private static function cutoffIn(CarbonImmutable $month): CarbonImmutable
    {
        return $month->startOfMonth()->setDay(min(self::cutoffDay(), $month->daysInMonth));
    }

    private static function firstPeriodStart(): ?CarbonImmutable
    {
        $value = config('payroll.first_period_start');

        return $value ? CarbonImmutable::parse($value)->startOfDay() : null;
    }
}
