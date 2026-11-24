<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Penjualan per menu dari POS XenPOS, diringkas per outlet + tanggal kerja (tanggal shift POS dibuka).
 * Dasar hitung pemakaian menurut resep dan prediksi belanja. Diisi ulang oleh `stok:sync-pos-sales`.
 * ID POS kosong ('') = tanpa varian, supaya unique index tetap berlaku (NULL tidak dianggap sama).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('pos_item_sales', function (Blueprint $t) {
            $t->id();
            $t->foreignId('outlet_id')->constrained('outlets')->cascadeOnDelete();
            $t->date('sales_date');
            $t->string('pos_item_id', 36);
            $t->string('pos_variant_id', 36)->default('');
            $t->string('item_name', 150);
            $t->string('variant_name', 150)->nullable();
            $t->string('category_name', 100)->nullable();
            $t->decimal('quantity', 12, 2); // terjual dikurangi refund

            $t->unique(['outlet_id', 'sales_date', 'pos_item_id', 'pos_variant_id'], 'pos_item_sales_unique');
        });

        // Berapa porsi menu yang memakai modifier tertentu (mis. "Tanpa Gula").
        Schema::create('pos_modifier_sales', function (Blueprint $t) {
            $t->id();
            $t->foreignId('outlet_id')->constrained('outlets')->cascadeOnDelete();
            $t->date('sales_date');
            $t->string('pos_item_id', 36);
            $t->string('pos_variant_id', 36)->default('');
            $t->string('pos_modifier_id', 36);
            $t->string('modifier_name', 150);
            $t->decimal('quantity', 12, 2);

            $t->unique(['outlet_id', 'sales_date', 'pos_item_id', 'pos_variant_id', 'pos_modifier_id'], 'pos_modifier_sales_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('pos_modifier_sales');
        Schema::dropIfExists('pos_item_sales');
    }
};
