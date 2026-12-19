<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Kategori barang jadi master per lini bisnis (nama + urutan) agar pengelompokan di form barang masuk/opname
 * tidak bergantung ketikan bebas. Teks kategori lama dipindah: nama yang sama (abaikan besar-kecil & spasi)
 * jadi satu kategori; urutan kategori mengikuti urutan barang pertamanya.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('stock_categories', function (Blueprint $table) {
            $table->id();
            $table->foreignId('business_line_id')->constrained()->cascadeOnDelete();
            $table->string('name', 50);
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamps();
            $table->unique(['business_line_id', 'name']);
        });

        Schema::table('stock_items', function (Blueprint $table) {
            $table->foreignId('stock_category_id')->nullable()->after('unit')->constrained()->nullOnDelete();
        });

        $rows = DB::table('stock_items')->whereNotNull('category')->where('category', '!=', '')
            ->orderBy('business_line_id')->orderBy('sort_order')->orderBy('name')->get(['id', 'business_line_id', 'category']);
        $ids = [];
        $order = [];
        foreach ($rows as $row) {
            $name = trim(preg_replace('/\s+/', ' ', $row->category));
            $key = $row->business_line_id.'|'.mb_strtolower($name);
            if (! isset($ids[$key])) {
                $order[$row->business_line_id] = ($order[$row->business_line_id] ?? 0) + 1;
                $ids[$key] = DB::table('stock_categories')->insertGetId([
                    'business_line_id' => $row->business_line_id, 'name' => $name, 'sort_order' => $order[$row->business_line_id],
                    'created_at' => now(), 'updated_at' => now(),
                ]);
            }
            DB::table('stock_items')->where('id', $row->id)->update(['stock_category_id' => $ids[$key]]);
        }

        Schema::table('stock_items', function (Blueprint $table) {
            $table->dropColumn('category');
        });
    }

    public function down(): void
    {
        Schema::table('stock_items', function (Blueprint $table) {
            $table->string('category', 50)->nullable()->after('unit');
        });
        foreach (DB::table('stock_categories')->get(['id', 'name']) as $category) {
            DB::table('stock_items')->where('stock_category_id', $category->id)->update(['category' => $category->name]);
        }
        Schema::table('stock_items', function (Blueprint $table) {
            $table->dropConstrainedForeignId('stock_category_id');
        });
        Schema::dropIfExists('stock_categories');
    }
};
