<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * stock_items.recap_usage_required: kolom Terpakai barang ini wajib diisi di setiap rekap (isi 0 bila tidak terpakai),
 * mis. Degan Utuh yang dikeluarkan tiap hari. Diset untuk barang bernama Degan / Degan Putih(an) / Degan Utuh(an).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('stock_items', function (Blueprint $table) {
            $table->boolean('recap_usage_required')->default(false)->after('can_waste');
        });

        $ids = DB::table('stock_items')->pluck('name', 'id')
            ->filter(fn (string $name) => preg_match('/^degan(\s+(putih|utuh)(an)?)?$/i', trim($name)))->keys();
        DB::table('stock_items')->whereIn('id', $ids)->update(['recap_usage_required' => true]);
    }

    public function down(): void
    {
        Schema::table('stock_items', function (Blueprint $table) {
            $table->dropColumn('recap_usage_required');
        });
    }
};
