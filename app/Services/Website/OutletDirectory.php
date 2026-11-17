<?php

namespace App\Services\Website;

use App\Models\Outlet;
use Carbon\CarbonImmutable;

/**
 * Daftar outlet untuk website publik. Outlet baru otomatis tampil begitu aktif & "Tampil di website"
 * dicentang di panel, jadi halaman tidak perlu diubah saat outlet bertambah.
 */
class OutletDirectory
{
    /**
     * @return list<array{id: int, name: string, area: ?string, address: ?string, phone: ?string, whatsapp: string,
     *     hours: string, open: string, close: string, is_open: bool, maps: string, photo: ?string,
     *     latitude: ?float, longitude: ?float}>
     */
    public function all(?CarbonImmutable $now = null): array
    {
        $now ??= CarbonImmutable::now('Asia/Jakarta');
        $minuteOfDay = $now->hour * 60 + $now->minute;

        return Outlet::onWebsite()->ordered()->get()->map(function (Outlet $outlet) use ($minuteOfDay) {
            $hours = OpeningHours::parse($outlet->opening_hours);

            return [
                'id' => $outlet->id,
                'name' => $outlet->shortName(),
                'area' => $outlet->website_area,
                'address' => $outlet->address,
                'phone' => $outlet->phone,
                'whatsapp' => self::whatsappNumber($outlet->phone) ?? config('website.whatsapp'),
                'hours' => $hours->label(),
                'open' => $hours->open,
                'close' => $hours->close,
                'is_open' => $hours->isOpenAt($minuteOfDay),
                'maps' => $outlet->mapsLink(),
                'photo' => $outlet->hasWebsitePhoto()
                    ? route('website.outlet-photo', ['outlet' => $outlet, 'v' => $outlet->updated_at?->timestamp])
                    : null,
                'latitude' => $outlet->latitude,
                'longitude' => $outlet->longitude,
            ];
        })->values()->all();
    }

    /**
     * Nomor HP Indonesia (08…, +62…, 62…) → format wa.me (62…). Nomor kantor / tidak valid → null.
     */
    public static function whatsappNumber(?string $phone): ?string
    {
        $digits = preg_replace('/\D+/', '', (string) $phone);
        $digits = match (true) {
            str_starts_with($digits, '62') => $digits,
            str_starts_with($digits, '0') => '62'.substr($digits, 1),
            default => '',
        };

        return preg_match('/^628\d{7,11}$/', $digits) ? $digits : null;
    }
}
