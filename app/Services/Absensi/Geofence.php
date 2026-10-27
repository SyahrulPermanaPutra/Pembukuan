<?php

namespace App\Services\Absensi;

use App\Models\Outlet;
use App\Support\Geo;

/**
 * Memeriksa apakah posisi GPS karyawan berada di dalam radius outlet.
 */
class Geofence
{
    /**
     * "flag" berisi alasan absensi perlu ditinjau admin (null = bersih).
     *
     * @return array{inside: bool, distance_m: ?int, radius_m: int, flag: ?string}
     */
    public function check(Outlet $outlet, ?float $latitude, ?float $longitude, ?float $accuracyM = null): array
    {
        $radius = $outlet->geofenceRadius();

        if (! $outlet->hasCoordinates()) {
            return ['inside' => false, 'distance_m' => null, 'radius_m' => $radius, 'flag' => 'Outlet belum punya koordinat'];
        }
        if (! Geo::isValidCoordinate($latitude, $longitude)) {
            return ['inside' => false, 'distance_m' => null, 'radius_m' => $radius, 'flag' => 'Lokasi perangkat tidak tersedia'];
        }

        $distance = (int) round(Geo::distanceMeters($latitude, $longitude, $outlet->latitude, $outlet->longitude));
        $flag = $accuracyM !== null && $accuracyM > config('absensi.max_accuracy_m')
            ? 'Akurasi GPS rendah ('.round($accuracyM).' m)'
            : null;

        return ['inside' => $distance <= $radius, 'distance_m' => $distance, 'radius_m' => $radius, 'flag' => $flag];
    }
}
