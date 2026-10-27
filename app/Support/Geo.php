<?php

namespace App\Support;

/**
 * Perhitungan jarak koordinat. Dipakai Jadwal (jarak domisili ke outlet)
 * dan Absensi (geofence).
 */
final class Geo
{
    private const EARTH_RADIUS_M = 6_371_000;

    /**
     * Jarak garis lurus (haversine) dalam meter.
     */
    public static function distanceMeters(float $lat1, float $lng1, float $lat2, float $lng2): float
    {
        $dLat = deg2rad($lat2 - $lat1);
        $dLng = deg2rad($lng2 - $lng1);
        $a = sin($dLat / 2) ** 2 + cos(deg2rad($lat1)) * cos(deg2rad($lat2)) * sin($dLng / 2) ** 2;

        return 2 * self::EARTH_RADIUS_M * asin(min(1.0, sqrt($a)));
    }

    public static function isValidCoordinate(?float $lat, ?float $lng): bool
    {
        return $lat !== null && $lng !== null && abs($lat) <= 90 && abs($lng) <= 180;
    }
}
