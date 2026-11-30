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

    /**
     * Bulan gaji (Y-m) yang dimiliki sebuah tanggal, mis. 30 Nov → "2026-12" (tutup buku 28).
     */
    public static function monthOf(CarbonInterface $date): string
    {
        return self::containing($date)[1]->format('Y-m');
    }

    /**
     * Nama bulan gaji, mis. "November 2026". Rentang yang bukan tepat satu periode tetap ditulis sebagai tanggal.
     */
    public static function label(CarbonInterface $from, CarbonInterface $to): string
    {
        [$start, $end] = self::forMonth($to->year, $to->month);
        if ($start->toDateString() === $from->toDateString() && $end->toDateString() === $to->toDateString()) {
            return $end->translatedFormat('F Y');
        }

        return $from->translatedFormat('d M').' – '.$to->translatedFormat('d M Y');
    }

    /**
     * Pilihan bulan gaji untuk form: "Y-m" => "November 2026", dari $back bulan lalu sampai $ahead bulan depan.
     *
     * @return array<string, string>
     */
    public static function monthOptions(int $back = 12, int $ahead = 1): array
    {
        $current = CarbonImmutable::createFromFormat('!Y-m', self::monthOf(today()));
        $options = [];
        for ($i = $ahead; $i >= -$back; $i--) {
            $m = $current->addMonthsNoOverflow($i);
            $options[$m->format('Y-m')] = $m->translatedFormat('F Y');
        }

        return $options;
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
