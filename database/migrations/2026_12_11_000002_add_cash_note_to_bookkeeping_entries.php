<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * cash_note: catatan manajer saat krosscek uang cash (mis. karyawan salah hitung / uang yang diterima berbeda).
 * Cash kini ikut dikrosscek manajer bersama QRIS & online food (lihat BookkeepingEntry::checkSections()).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('bookkeeping_entries', function (Blueprint $table) {
            $table->string('cash_note')->nullable()->after('tf_pesanan');
        });
    }

    public function down(): void
    {
        Schema::table('bookkeeping_entries', function (Blueprint $table) {
            $table->dropColumn('cash_note');
        });
    }
};
