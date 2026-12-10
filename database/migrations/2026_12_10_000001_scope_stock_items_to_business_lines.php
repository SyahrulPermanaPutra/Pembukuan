<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * - stock_items.business_line_id: barang milik satu lini bisnis; semua outlet lini itu memakai daftar barang yang sama.
 *   Barang lama = lini Degan. Nama unik per lini (cafe boleh punya "Gula" sendiri).
 *   Saldo barang di outlet lini lain dibuang bila masih 0 dan belum pernah ada catatan.
 * - stock_items.can_waste: barang yang bisa dicatat rusak/susut dari form rekap (degan, cup, gula, ...).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('stock_items', function (Blueprint $table) {
            $table->foreignId('business_line_id')->nullable()->after('id')->constrained('business_lines')->restrictOnDelete();
            $table->boolean('can_waste')->default(false)->after('daily_count');
        });

        $degan = DB::table('business_lines')->where('code', 'degan')->value('id');
        DB::table('stock_items')->update(['business_line_id' => $degan]);
        DB::table('stock_items')->whereIn(DB::raw('LOWER(name)'), ['degan', 'degan ijo', 'cup', 'cup teh', 'gula'])->update(['can_waste' => true]);

        Schema::table('stock_items', function (Blueprint $table) {
            $table->foreignId('business_line_id')->nullable(false)->change();
            $table->dropUnique(['name']);
            $table->unique(['business_line_id', 'name']);
        });

        DB::table('stock_levels')
            ->join('stock_items', 'stock_items.id', '=', 'stock_levels.stock_item_id')
            ->join('outlets', 'outlets.id', '=', 'stock_levels.outlet_id')
            ->whereColumn('outlets.business_line_id', '!=', 'stock_items.business_line_id')
            ->where('stock_levels.quantity', 0)
            ->whereNotExists(fn ($q) => $q->from('stock_movements')
                ->whereColumn('stock_movements.outlet_id', 'stock_levels.outlet_id')
                ->whereColumn('stock_movements.stock_item_id', 'stock_levels.stock_item_id'))
            ->pluck('stock_levels.id')
            ->chunk(500)
            ->each(fn ($ids) => DB::table('stock_levels')->whereIn('id', $ids)->delete());
    }

    public function down(): void
    {
        Schema::table('stock_items', function (Blueprint $table) {
            $table->dropUnique(['business_line_id', 'name']);
            $table->unique('name');
            $table->dropConstrainedForeignId('business_line_id');
            $table->dropColumn('can_waste');
        });
    }
};
