<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Hitung sisa barang stasiun, sekali per stasiun per hari kerja (biasanya shift CL saat tutup).
 * station_count_items menyimpan rumusnya sebagai snapshot:
 *   usage = opening (sisa hitungan sebelumnya) + received (diterima dari gudang) - spoiled - wasted - closing (sisa fisik).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('station_counts', function (Blueprint $t) {
            $t->id();
            $t->foreignId('outlet_id')->constrained()->restrictOnDelete();
            $t->foreignId('station_id')->constrained()->restrictOnDelete();
            $t->date('count_date');
            $t->foreignId('employee_id')->constrained()->restrictOnDelete();
            $t->timestamps();
            $t->unique(['station_id', 'count_date']);
            $t->index(['outlet_id', 'count_date']);
        });

        Schema::create('station_count_items', function (Blueprint $t) {
            $t->id();
            $t->foreignId('station_count_id')->constrained()->cascadeOnDelete();
            $t->foreignId('stock_item_id')->constrained()->restrictOnDelete();
            $t->decimal('opening', 12, 2);
            $t->decimal('received', 12, 2);
            $t->decimal('spoiled', 12, 2);
            $t->decimal('wasted', 12, 2);
            $t->decimal('closing', 12, 2);
            $t->decimal('usage', 12, 2);
            $t->unique(['station_count_id', 'stock_item_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('station_count_items');
        Schema::dropIfExists('station_counts');
    }
};
