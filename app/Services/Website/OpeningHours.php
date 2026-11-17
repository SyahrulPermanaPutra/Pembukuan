<?php

namespace App\Services\Website;

/**
 * Jam buka outlet untuk website, dibaca dari teks bebas kolom "Jam operasional"
 * (mis. "08.30 – 23.00", "8:30-23:00 WIB"). Tidak terbaca / kosong → jam bawaan config.
 */
final class OpeningHours
{
    private function __construct(public readonly string $open, public readonly string $close) {}

    public static function parse(?string $text): self
    {
        if ($text !== null && preg_match('/(\d{1,2})[.:](\d{2}).*?(\d{1,2})[.:](\d{2})/', $text, $m)) {
            [$openHour, $openMinute, $closeHour, $closeMinute] = array_map('intval', array_slice($m, 1));
            if ($openHour < 24 && $closeHour <= 24 && $openMinute < 60 && $closeMinute < 60) {
                return new self(sprintf('%02d:%02d', $openHour, $openMinute), sprintf('%02d:%02d', $closeHour, $closeMinute));
            }
        }

        $default = config('website.default_hours');

        return new self($default['open'], $default['close']);
    }

    /**
     * "08.30–23.00" untuk ditampilkan.
     */
    public function label(): string
    {
        return str_replace(':', '.', $this->open).'–'.str_replace(':', '.', $this->close);
    }

    /**
     * Status buka pada menit ke-n hari itu (WIB). Mendukung jam tutup lewat tengah malam.
     */
    public function isOpenAt(int $minuteOfDay): bool
    {
        $open = self::minutes($this->open);
        $close = self::minutes($this->close);

        return $close > $open
            ? $minuteOfDay >= $open && $minuteOfDay < $close
            : $minuteOfDay >= $open || $minuteOfDay < $close;
    }

    private static function minutes(string $time): int
    {
        [$hour, $minute] = array_map('intval', explode(':', $time));

        return $hour * 60 + $minute;
    }
}
