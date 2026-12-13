<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Jadwal berstasiun (cafe):
 *  - outlet_station_needs: total orang per stasiun per hari (mis. Bar 4, Kitchen 4, CS 2); shift tiap orang
 *    mengikuti request-nya. outlet_shift_stations kini = MINIMAL orang per stasiun di shift itu (mis. OP 1, CL 1).
 *  - krs_entries.is_strict: jam yang sama sekali tidak bisa (magang, bimbingan): generator tidak menempatkan
 *    karyawan di shift yang bentrok, bukan sekadar menghindari.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('outlet_station_needs', function (Blueprint $t) {
            $t->id();
            $t->foreignId('outlet_id')->constrained()->cascadeOnDelete();
            $t->foreignId('station_id')->constrained()->cascadeOnDelete();
            $t->unsignedTinyInteger('weekday_need')->default(0);
            $t->unsignedTinyInteger('weekend_need')->default(0);
            $t->timestamps();
            $t->unique(['outlet_id', 'station_id']);
        });

        Schema::table('krs_entries', function (Blueprint $t) {
            $t->boolean('is_strict')->default(false)->after('course');
        });
    }

    public function down(): void
    {
        Schema::table('krs_entries', function (Blueprint $t) {
            $t->dropColumn('is_strict');
        });
        Schema::dropIfExists('outlet_station_needs');
    }
};
