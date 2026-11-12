<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Kuota libur per hari per outlet (tim). Kosong = pakai kuota default di Generate Jadwal.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('outlets', function (Blueprint $table) {
            $table->unsignedTinyInteger('leave_quota_per_day')->nullable()->after('geofence_radius_m');
        });
    }

    public function down(): void
    {
        Schema::table('outlets', function (Blueprint $table) {
            $table->dropColumn('leave_quota_per_day');
        });
    }
};
