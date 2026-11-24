<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Resep menu (sama untuk semua outlet): bahan per porsi menu POS + efek modifier POS
 * (mis. "Tanpa Gula" = gula ×0). Bahan resep boleh memakai satuan kecil (g, pcs) yang
 * dikonversi ke satuan stok lewat stock_items.recipe_unit_per_unit (mis. 1 kg = 1000 g).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('stock_items', function (Blueprint $t) {
            $t->string('recipe_unit', 20)->nullable()->after('unit');                       // null = resep pakai satuan stok
            $t->decimal('recipe_unit_per_unit', 12, 4)->nullable()->after('recipe_unit');   // isi 1 satuan stok dalam satuan resep
        });

        // Katalog menu & modifier dari POS, diperbarui otomatis dari pos_item_sales / pos_modifier_sales.
        Schema::create('pos_menus', function (Blueprint $t) {
            $t->id();
            $t->string('pos_item_id', 36);
            $t->string('pos_variant_id', 36)->default('');
            $t->string('name', 150);
            $t->string('variant_name', 150)->nullable();
            $t->string('category_name', 100)->nullable();
            $t->date('last_sold_on')->nullable();
            $t->timestamps();

            $t->unique(['pos_item_id', 'pos_variant_id']);
        });

        Schema::create('recipe_lines', function (Blueprint $t) {
            $t->id();
            $t->foreignId('pos_menu_id')->constrained('pos_menus')->cascadeOnDelete();
            $t->foreignId('stock_item_id')->constrained('stock_items')->restrictOnDelete();
            $t->decimal('quantity', 12, 3); // per porsi, dalam satuan resep barang

            $t->unique(['pos_menu_id', 'stock_item_id']);
        });

        Schema::create('pos_modifiers', function (Blueprint $t) {
            $t->id();
            $t->string('pos_modifier_id', 36)->unique();
            $t->string('name', 150);
            $t->timestamps();
        });

        // Per porsi bermodifier: takaran bahan di resep × multiplier, lalu + extra_quantity.
        Schema::create('modifier_effects', function (Blueprint $t) {
            $t->id();
            $t->foreignId('pos_modifier_id')->constrained('pos_modifiers')->cascadeOnDelete();
            $t->foreignId('stock_item_id')->constrained('stock_items')->restrictOnDelete();
            $t->decimal('multiplier', 6, 3)->default(1);
            $t->decimal('extra_quantity', 12, 3)->default(0); // satuan resep barang

            $t->unique(['pos_modifier_id', 'stock_item_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('modifier_effects');
        Schema::dropIfExists('pos_modifiers');
        Schema::dropIfExists('recipe_lines');
        Schema::dropIfExists('pos_menus');
        Schema::table('stock_items', function (Blueprint $t) {
            $t->dropColumn(['recipe_unit', 'recipe_unit_per_unit']);
        });
    }
};
