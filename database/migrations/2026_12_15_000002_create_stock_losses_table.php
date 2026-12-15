<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Laporan barang rusak/terbuang di stasiun (lini berstasiun): Spoiled = kesalahan orang, Wasted = terlalu lama disimpan.
 * Alasan & foto wajib. Tidak mengubah stok gudang (barangnya sudah keluar ke stasiun); mengurangi saldo stasiun.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('stock_losses', function (Blueprint $t) {
            $t->id();
            $t->foreignId('outlet_id')->constrained()->restrictOnDelete();
            $t->foreignId('station_id')->constrained()->restrictOnDelete();
            $t->foreignId('stock_item_id')->constrained()->restrictOnDelete();
            $t->foreignId('employee_id')->constrained()->restrictOnDelete();
            $t->foreignId('outlet_shift_id')->nullable()->constrained()->nullOnDelete();
            $t->date('loss_date');
            $t->string('type', 10); // spoiled | wasted
            $t->decimal('quantity', 12, 2);
            $t->string('reason', 500);
            $t->string('photo_path');
            $t->timestamps();
            $t->index(['station_id', 'loss_date']);
            $t->index(['outlet_id', 'loss_date']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('stock_losses');
    }
};
