<?php

namespace Database\Seeders;

use App\Models\Outlet;
use Illuminate\Database\Seeder;

/**
 * Salin semua shift (jam, kapasitas, cara pengisian, rekap) + kebutuhan orang per stasiun
 * dari Toko Kopi Tiada Tara ke Rubana Coffee & Space (sama-sama lini Cafe).
 * Aman dijalankan ulang: shift yang sudah ada di Rubana (nama sama) tidak ditimpa.
 *   php artisan db:seed --class=RubanaShiftSeeder --force
 */
class RubanaShiftSeeder extends Seeder
{
    private const FROM = 'tiada-tara';

    private const TO = 'rubana';

    public function run(): void
    {
        $from = Outlet::where('code', self::FROM)->with('shifts.stationCapacities')->first();
        $to = Outlet::where('code', self::TO)->first();

        if ($from === null || $to === null) {
            $this->command?->error('Outlet '.($from === null ? self::FROM : self::TO).' tidak ditemukan.');

            return;
        }
        if ($from->business_line_id !== $to->business_line_id) {
            $this->command?->error("{$from->name} dan {$to->name} beda lini bisnis: stasiunnya tidak bisa disalin.");

            return;
        }

        $created = 0;
        foreach ($from->shifts as $source) {
            $shift = $to->shifts()->firstOrCreate(['name' => $source->name], $source->only([
                'label', 'start_time', 'end_time', 'capacity', 'fill_mode', 'requires_recap', 'recap_opens_before_end_minutes', 'sort_order',
            ]));
            $created += (int) $shift->wasRecentlyCreated;

            foreach ($source->stationCapacities as $capacity) {
                $shift->stationCapacities()->firstOrCreate(
                    ['station_id' => $capacity->station_id],
                    $capacity->only(['weekday_capacity', 'weekend_capacity']),
                );
            }
        }

        $this->command?->info("{$to->name}: {$created} shift baru disalin dari {$from->name} (total {$from->shifts->count()} shift).");
    }
}
