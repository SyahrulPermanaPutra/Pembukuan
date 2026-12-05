<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Hitung fisik Cup & Cup Teh dari form rekap shift, hanya informasi (nama barang => jumlah); stok tidak berubah.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('bookkeeping_entries', function (Blueprint $table) {
            $table->json('physical_info')->nullable()->after('warning_reason');
        });
    }

    public function down(): void
    {
        Schema::table('bookkeeping_entries', function (Blueprint $table) {
            $table->dropColumn('physical_info');
        });
    }
};
