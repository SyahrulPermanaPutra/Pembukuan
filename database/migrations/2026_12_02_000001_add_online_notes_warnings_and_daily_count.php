<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * - Catatan admin per online food (GoFood/GrabFood/ShopeeFood) dari cek aplikasi; nominalnya tetap dari POS.
 * - warning_reason: peringatan rekap yang TIDAK mengeluarkan shift dari gaji (beda dengan is_flagged).
 * - stock_items.daily_count: barang yang boleh dihitung fisik tiap hari dari form rekap (degan putihan & ijo).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('bookkeeping_entries', function (Blueprint $table) {
            $table->string('gofood_note')->nullable()->after('tf_pesanan');
            $table->string('grabfood_note')->nullable()->after('gofood_note');
            $table->string('spfood_note')->nullable()->after('grabfood_note');
            $table->text('warning_reason')->nullable()->after('flag_reason');
        });

        Schema::table('stock_items', function (Blueprint $table) {
            $table->boolean('daily_count')->default(false)->after('is_active');
        });

        // Degan (putihan & ijo) jumlahnya cepat berubah: boleh hitung fisik harian. Admin bisa ubah di Barang.
        DB::table('stock_items')->where('name', 'like', '%degan%')->update(['daily_count' => true]);
    }

    public function down(): void
    {
        Schema::table('bookkeeping_entries', function (Blueprint $table) {
            $table->dropColumn(['gofood_note', 'grabfood_note', 'spfood_note', 'warning_reason']);
        });

        Schema::table('stock_items', function (Blueprint $table) {
            $table->dropColumn('daily_count');
        });
    }
};
