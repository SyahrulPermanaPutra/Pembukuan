<?php

namespace App\Http\Controllers\Karyawan;

use App\Http\Controllers\Controller;
use App\Models\Outlet;
use App\Support\Geo;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Info lokasi outlet + jarak dari domisili karyawan.
 */
class OutletController extends Controller
{
    public function __invoke(Request $request): View
    {
        $employee = $request->user('employee');

        $outlets = Outlet::active()->forLine($employee->business_line_id)->ordered()->get()->map(function (Outlet $outlet) use ($employee) {
            $distance = match (true) {
                $outlet->hasCoordinates() && Geo::isValidCoordinate($employee->latitude, $employee->longitude) => number_format(Geo::distanceMeters($employee->latitude, $employee->longitude, $outlet->latitude, $outlet->longitude) / 1000, 2, ',', '.').' km',
                $this->domicileMatches($employee->domicile, $outlet->address) => 'sekitar domisili',
                default => '—',
            };

            return ['outlet' => $outlet, 'distance' => $distance];
        });

        return view('karyawan.outlets', compact('employee', 'outlets'));
    }

    /**
     * Fallback tanpa koordinat: ada kata (>= 4 huruf) dari domisili yang muncul di alamat outlet.
     */
    private function domicileMatches(?string $domicile, ?string $address): bool
    {
        if (! $domicile || ! $address) {
            return false;
        }

        $address = mb_strtolower($address);

        return collect(preg_split('/[\s,]+/', mb_strtolower($domicile)))
            ->contains(fn (string $token) => mb_strlen($token) >= 4 && str_contains($address, $token));
    }
}
