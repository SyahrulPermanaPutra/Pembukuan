<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Permintaan barang stasiun ke gudang (lini berstasiun: Cafe Tiada Tara, Rubana):
 *  - station_stock_item : barang yang boleh diminta tiap stasiun (satu barang bisa untuk beberapa stasiun)
 *  - stock_requests     : pengajuan karyawan (pengaju = penerima), status Disiapkan -> Diterima / Diterima Sebagian / Kosong
 *  - stock_request_items: jumlah diminta vs diberikan gudang
 *  - stock_movements    : pergerakan "issue" (keluar ke stasiun) menyimpan stasiun & permintaannya
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('station_stock_item', function (Blueprint $t) {
            $t->id();
            $t->foreignId('station_id')->constrained()->cascadeOnDelete();
            $t->foreignId('stock_item_id')->constrained()->cascadeOnDelete();
            $t->unique(['station_id', 'stock_item_id']);
        });

        Schema::create('stock_requests', function (Blueprint $t) {
            $t->id();
            $t->foreignId('outlet_id')->constrained()->restrictOnDelete();
            $t->foreignId('station_id')->constrained()->restrictOnDelete();
            $t->foreignId('employee_id')->constrained()->restrictOnDelete();
            $t->foreignId('outlet_shift_id')->nullable()->constrained()->nullOnDelete();
            $t->date('request_date');
            $t->string('status', 20)->default('prepared');
            $t->string('note')->nullable();
            $t->foreignId('handed_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamp('handed_at')->nullable();
            $t->timestamp('cancelled_at')->nullable();
            $t->timestamps();
            $t->index(['outlet_id', 'status']);
            $t->index(['station_id', 'request_date']);
        });

        Schema::create('stock_request_items', function (Blueprint $t) {
            $t->id();
            $t->foreignId('stock_request_id')->constrained()->cascadeOnDelete();
            $t->foreignId('stock_item_id')->constrained()->restrictOnDelete();
            $t->decimal('quantity_requested', 12, 2);
            $t->decimal('quantity_given', 12, 2)->nullable();
            $t->unique(['stock_request_id', 'stock_item_id']);
        });

        Schema::table('stock_movements', function (Blueprint $t) {
            $t->foreignId('station_id')->nullable()->after('stock_count_id')->constrained()->nullOnDelete();
            $t->foreignId('stock_request_id')->nullable()->after('station_id')->constrained()->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('stock_movements', function (Blueprint $t) {
            $t->dropConstrainedForeignId('stock_request_id');
            $t->dropConstrainedForeignId('station_id');
        });
        Schema::dropIfExists('stock_request_items');
        Schema::dropIfExists('stock_requests');
        Schema::dropIfExists('station_stock_item');
    }
};
