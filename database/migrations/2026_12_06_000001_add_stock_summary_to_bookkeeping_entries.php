<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Ringkasan stok saat rekap dikirim, per barang: terpakai shift ini (manual / POS), sisa sistem, fisik (bila diisi).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('bookkeeping_entries', function (Blueprint $table) {
            $table->json('stock_summary')->nullable()->after('physical_info');
        });
    }

    public function down(): void
    {
        Schema::table('bookkeeping_entries', function (Blueprint $table) {
            $table->dropColumn('stock_summary');
        });
    }
};
