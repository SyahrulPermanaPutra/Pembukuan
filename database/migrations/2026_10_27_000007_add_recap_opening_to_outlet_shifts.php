<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Jam buka rekap pembukuan diatur per shift outlet (Outlet → Shift).
 * null = ikut default KASIR_RECAP_OPENS_BEFORE_END_MINUTES; 1440 = sejak shift mulai.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('outlet_shifts', function (Blueprint $t) {
            $t->unsignedSmallInteger('recap_opens_before_end_minutes')->nullable()->after('requires_recap');
        });
    }

    public function down(): void
    {
        Schema::table('outlet_shifts', function (Blueprint $t) {
            $t->dropColumn('recap_opens_before_end_minutes');
        });
    }
};
