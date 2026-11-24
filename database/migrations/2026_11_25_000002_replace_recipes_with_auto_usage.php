<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Resep detail per menu dibatalkan (owner 24 Nov 2026): takaran semua menu sama, yang dihitung
 * hanya Cup, Cup Teh, Yakult, Madu, dicatat otomatis sebagai pemakaian harian dari penjualan POS.
 * Madu dijual & distok per sachet.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::dropIfExists('modifier_effects');
        Schema::dropIfExists('pos_modifiers');
        Schema::dropIfExists('recipe_lines');
        Schema::dropIfExists('pos_menus');
        if (Schema::hasColumn('stock_items', 'recipe_unit')) {
            Schema::table('stock_items', function (Blueprint $t) {
                $t->dropColumn(['recipe_unit', 'recipe_unit_per_unit']);
            });
        }

        // Pemakaian yang dicatat sistem dari penjualan POS (bukan input PIC).
        Schema::table('stock_movements', function (Blueprint $t) {
            $t->boolean('is_automatic')->default(false)->after('note');
        });

        DB::table('stock_items')->where('name', 'Madu')->where('unit', 'botol')->update(['unit' => 'sachet']);
    }

    public function down(): void
    {
        Schema::table('stock_movements', function (Blueprint $t) {
            $t->dropColumn('is_automatic');
        });
    }
};
