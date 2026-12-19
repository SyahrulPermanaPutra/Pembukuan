<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Terpakai Gula wajib diisi di form rekap lini Degan (seperti Degan): toggle "Wajib di rekap" dinyalakan.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::table('stock_items')
            ->whereIn('business_line_id', DB::table('business_lines')->where('code', 'degan')->select('id'))
            ->where('name', 'Gula')
            ->update(['recap_usage_required' => true]);
    }

    public function down(): void
    {
        DB::table('stock_items')
            ->whereIn('business_line_id', DB::table('business_lines')->where('code', 'degan')->select('id'))
            ->where('name', 'Gula')
            ->update(['recap_usage_required' => false]);
    }
};
