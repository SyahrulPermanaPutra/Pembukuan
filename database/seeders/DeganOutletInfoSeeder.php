<?php

namespace Database\Seeders;

use App\Models\BusinessLine;
use App\Models\Outlet;
use Illuminate\Database\Seeder;

/**
 * Info outlet lini Degan Ndhul dari Google Maps (Des 2026): alamat, telepon, koordinat, link Maps.
 * Hanya mengisi kolom yang masih kosong (isian admin tidak ditimpa). Outlet dicari dari nama
 * di lini Degan; outlet yang belum ada hanya dilaporkan, tidak dibuat.
 *   php artisan db:seed --class=DeganOutletInfoSeeder --force
 */
class DeganOutletInfoSeeder extends Seeder
{
    /** Kata kunci nama outlet => info dari Maps. */
    private const OUTLETS = [
        'Ngagel' => [
            'address' => 'Jl. Ngagel Rejo Kidul No.23, Ngagelrejo, Kec. Wonokromo, Surabaya, Jawa Timur 60245',
            'phone' => null,
            'latitude' => -7.2965262,
            'longitude' => 112.7456595,
            'maps_url' => 'https://maps.app.goo.gl/XndUdGWhcrFRUXNh9',
        ],
        'Ketintang' => [
            'address' => 'Jl. Ketintang No.42, Ketintang, Kec. Gayungan, Surabaya, Jawa Timur 60231',
            'phone' => '0812-5242-1997',
            'latitude' => -7.3084418,
            'longitude' => 112.7261807,
            'maps_url' => 'https://maps.app.goo.gl/gbrhYBrs8wMdn2a16',
        ],
        'Rungkut' => [
            'address' => 'Jl. Raya Medokan Sawah No.4, Medokan Ayu, Kec. Rungkut, Surabaya, Jawa Timur 60295',
            'phone' => '0812-5242-1997',
            'latitude' => -7.332991,
            'longitude' => 112.792225,
            'maps_url' => 'https://maps.app.goo.gl/JGz5eEUHDyPi9eNn8',
        ],
        'Keputih' => [
            'address' => 'Jl. Keputih Tegal, Keputih, Kec. Sukolilo, Surabaya, Jawa Timur 60111',
            'phone' => '0812-5242-1997',
            'latitude' => -7.2915325,
            'longitude' => 112.80154,
            'maps_url' => 'https://maps.app.goo.gl/LrmZAHsSQo5VNYDR9',
        ],
        'Merr' => [
            'address' => 'Jl. Dr. Ir. H. Soekarno No.556, Penjaringan Sari, Kec. Rungkut, Surabaya, Jawa Timur 60293',
            'phone' => '0812-5242-1997',
            'latitude' => -7.3262666,
            'longitude' => 112.7814552,
            'maps_url' => 'https://maps.app.goo.gl/cpenqzPjsWzCF5TN6',
        ],
    ];

    public function run(): void
    {
        $lineId = BusinessLine::defaultId();

        foreach (self::OUTLETS as $keyword => $info) {
            $outlet = Outlet::query()->forLine($lineId)->where('name', 'like', "%{$keyword}%")->first();
            if ($outlet === null) {
                $this->command?->warn("Outlet {$keyword} belum ada di lini Degan: buat dulu di panel, lalu jalankan ulang seeder ini.");

                continue;
            }

            $filled = [];
            foreach ($info as $column => $value) {
                if ($value !== null && blank($outlet->{$column})) {
                    $outlet->{$column} = $value;
                    $filled[] = $column;
                }
            }
            $outlet->save();

            $this->command?->info("{$outlet->name}: ".($filled ? 'diisi '.implode(', ', $filled) : 'sudah lengkap, tidak diubah'));
        }
    }
}
