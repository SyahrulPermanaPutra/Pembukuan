<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Jam operasional per hari (lini berstasiun): generator memastikan tiap stasiun selalu ada orang selama buka.
 * Tutup <= buka berarti keesokan harinya; jam sama = 24 jam (lihat Outlet::operatingHoursOn).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('outlets', function (Blueprint $t) {
            $t->json('operating_hours')->nullable()->after('opening_hours');
        });

        // Jam dari owner, 14 Des 2026.
        $hours = [
            // Senin-Kamis 08.00-03.00; Jumat 08.00 nonstop sampai Senin 03.00.
            'tiada-tara' => [
                ['days' => [1, 2, 3, 4, 7], 'open' => '08:00', 'close' => '03:00'],
                ['days' => [5, 6], 'open' => '08:00', 'close' => '08:00'],
            ],
            'rubana' => [
                ['days' => [1, 2, 3, 4, 5, 6, 7], 'open' => '07:00', 'close' => '01:00'],
            ],
        ];
        foreach ($hours as $code => $rows) {
            DB::table('outlets')->where('code', $code)->update(['operating_hours' => json_encode($rows)]);
        }
    }

    public function down(): void
    {
        Schema::table('outlets', fn (Blueprint $t) => $t->dropColumn('operating_hours'));
    }
};
