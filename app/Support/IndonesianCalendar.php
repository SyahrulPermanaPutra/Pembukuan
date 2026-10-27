<?php

namespace App\Support;

use Carbon\CarbonImmutable;

/**
 * Nama hari/bulan Indonesia dan helper rentang tanggal bulanan.
 */
final class IndonesianCalendar
{
    /** @var array<int, string> ISO day-of-week => nama */
    public const DAYS = [1 => 'Senin', 2 => 'Selasa', 3 => 'Rabu', 4 => 'Kamis', 5 => 'Jumat', 6 => 'Sabtu', 7 => 'Minggu'];

    /** @var array<int, string> */
    public const MONTHS = [
        1 => 'Januari', 2 => 'Februari', 3 => 'Maret', 4 => 'April', 5 => 'Mei', 6 => 'Juni',
        7 => 'Juli', 8 => 'Agustus', 9 => 'September', 10 => 'Oktober', 11 => 'November', 12 => 'Desember',
    ];

    public static function dayName(int $isoDayOfWeek): string
    {
        return self::DAYS[$isoDayOfWeek] ?? '-';
    }

    public static function monthName(int $month): string
    {
        return self::MONTHS[$month] ?? '-';
    }

    public static function monthStart(int $year, int $month): CarbonImmutable
    {
        return CarbonImmutable::create($year, $month, 1)->startOfDay();
    }

    public static function daysInMonth(int $year, int $month): int
    {
        return self::monthStart($year, $month)->daysInMonth;
    }

    /**
     * Batasi rentang tanggal ke dalam bulan yang diminta. Input kosong/di luar bulan
     * diabaikan (default = seluruh bulan); rentang terbalik ditukar.
     *
     * @return array{0: int, 1: int, 2: string, 3: string} [hari awal, hari akhir, Y-m-d awal, Y-m-d akhir]
     */
    public static function clampRange(int $year, int $month, ?string $from = null, ?string $to = null): array
    {
        $days = self::daysInMonth($year, $month);
        $prefix = sprintf('%04d-%02d-', $year, $month);
        $pick = function (?string $value, int $fallback) use ($prefix, $days): int {
            if ($value && str_starts_with($value, $prefix)) {
                $day = (int) substr($value, 8, 2);
                if ($day >= 1 && $day <= $days) {
                    return $day;
                }
            }

            return $fallback;
        };

        $start = $pick($from, 1);
        $end = $pick($to, $days);
        if ($start > $end) {
            [$start, $end] = [$end, $start];
        }

        return [$start, $end, $prefix.sprintf('%02d', $start), $prefix.sprintf('%02d', $end)];
    }

    /**
     * Preset tombol cepat (minggu ke-1..4) untuk tampilan jadwal.
     *
     * @return list<array{label: string, from: string, to: string}>
     */
    public static function weekPresets(int $year, int $month): array
    {
        $days = self::daysInMonth($year, $month);
        $prefix = sprintf('%04d-%02d-', $year, $month);

        return collect([[1, 7], [8, 14], [15, 21], [22, $days]])
            ->map(fn (array $range) => [
                'label' => "{$range[0]} – {$range[1]}",
                'from' => $prefix.sprintf('%02d', $range[0]),
                'to' => $prefix.sprintf('%02d', $range[1]),
            ])
            ->all();
    }

    /**
     * [1,3,4,5,8,12,13] -> "1, 3-5, 8, 12, 13" (rentang >= 3 hari diringkas).
     *
     * @param  iterable<int>  $days
     */
    public static function compressDays(iterable $days): string
    {
        $days = collect($days)->map(fn ($d) => (int) $d)->unique()->sort()->values();
        if ($days->isEmpty()) {
            return '—';
        }

        $parts = [];
        $start = $prev = $days->first();
        foreach ($days->slice(1)->push(PHP_INT_MAX) as $day) {
            if ($day === $prev + 1) {
                $prev = $day;

                continue;
            }
            $parts[] = match (true) {
                $start === $prev => (string) $start,
                $prev === $start + 1 => "{$start}, {$prev}",
                default => "{$start}-{$prev}",
            };
            $start = $prev = $day;
        }

        return implode(', ', $parts);
    }
}
