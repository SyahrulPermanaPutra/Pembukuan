<?php

namespace Tests\Unit;

use App\Models\Outlet;
use App\Services\Absensi\DynamicQrToken;
use App\Services\Absensi\Geofence;
use Carbon\CarbonImmutable;
use Tests\TestCase;

class AbsensiFoundationTest extends TestCase
{
    private function outlet(array $attributes = []): Outlet
    {
        return (new Outlet)->forceFill($attributes + ['id' => 7, 'latitude' => -7.2905, 'longitude' => 112.7960, 'geofence_radius_m' => 100]);
    }

    public function test_qr_token_is_valid_within_window_and_grace(): void
    {
        $qr = new DynamicQrToken('secret', 30, 1);
        $now = CarbonImmutable::parse('2026-11-01 08:00:05');
        $token = $qr->issue($this->outlet(), $now);

        $this->assertSame(['outlet_id' => 7, 'window' => $qr->windowAt($now)], $qr->verify($token, $now));
        $this->assertNotNull($qr->verify($token, $now->addSeconds(30)), 'masih dalam toleransi 1 window');
        $this->assertNull($qr->verify($token, $now->addSeconds(61)), 'kedaluwarsa');
        $this->assertNull($qr->verify($token, $now->subSeconds(30)), 'token dari masa depan');
    }

    public function test_tampered_or_foreign_qr_token_is_rejected(): void
    {
        $now = CarbonImmutable::parse('2026-11-01 08:00:00');
        $token = (new DynamicQrToken('secret', 30, 1))->issue($this->outlet(), $now);
        [$v, , $w, $sig] = explode('.', $token);

        $this->assertNull((new DynamicQrToken('secret', 30, 1))->verify("{$v}.8.{$w}.{$sig}", $now));
        $this->assertNull((new DynamicQrToken('other-secret', 30, 1))->verify($token, $now));
        $this->assertNull((new DynamicQrToken('secret', 30, 1))->verify('garbage', $now));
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
