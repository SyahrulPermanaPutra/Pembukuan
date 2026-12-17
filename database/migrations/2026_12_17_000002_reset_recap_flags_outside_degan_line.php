<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Hitung harian, Minus, Wajib di rekap hanya untuk form rekap Degan. Barang lini lain yang terlanjur dinyalakan
 * dimatikan (Hitung harian membuat barang hilang dari Opname gudang). Toggle-nya kini disembunyikan di lini lain.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::table('stock_items')
            ->whereNotIn('business_line_id', DB::table('business_lines')->where('code', 'degan')->select('id'))
            ->update(['daily_count' => false, 'can_waste' => false, 'recap_usage_required' => false]);
    }

    public function down(): void
    {
        // Nilai lama tidak disimpan; tidak dikembalikan.
    }
};
