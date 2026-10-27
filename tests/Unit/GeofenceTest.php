<?php

namespace Tests\Unit;

use App\Models\Outlet;
use App\Services\Absensi\Geofence;
use Tests\TestCase;

class GeofenceTest extends TestCase
{
    private function outlet(array $attributes = []): Outlet
    {
        return (new Outlet)->forceFill($attributes + ['id' => 7, 'latitude' => -7.2905, 'longitude' => 112.7960, 'geofence_radius_m' => 100]);
    }

    public function test_geofence_inside_and_outside(): void
    {
        $geofence = new Geofence;

        $inside = $geofence->check($this->outlet(), -7.2908, 112.7962, 10);
        $this->assertTrue($inside['inside']);
        $this->assertNull($inside['flag']);

        $outside = $geofence->check($this->outlet(), -7.2990, 112.7960, 10); // ~950 m
        $this->assertFalse($outside['inside']);
        $this->assertGreaterThan(900, $outside['distance_m']);
    }

    public function test_geofence_flags_poor_accuracy_and_missing_data(): void
    {
        $geofence = new Geofence;

        $this->assertNotNull($geofence->check($this->outlet(), -7.2905, 112.7960, 500)['flag']);
        $this->assertFalse($geofence->check($this->outlet(['latitude' => null]), -7.29, 112.79)['inside']);
        $this->assertFalse($geofence->check($this->outlet(), null, null)['inside']);
    }
}
