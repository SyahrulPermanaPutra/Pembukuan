<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Modul Stok: master barang, saldo stok per outlet (dengan batas minimum), buku pergerakan stok,
 * transfer antar outlet (kirim → terima), dan stok opname mingguan (fisik vs sistem).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('stock_items', function (Blueprint $t) {
            $t->id();
            $t->string('name', 100)->unique();
            $t->string('unit', 20);                     // pcs, kg, liter, pack, ...
            $t->string('category', 50)->nullable();
            $t->decimal('default_min_quantity', 12, 2)->default(0); // dipakai saat outlet baru dibuat
            $t->boolean('is_active')->default(true);
            $t->unsignedSmallInteger('sort_order')->default(0);
            $t->timestamps();
        });

        // Saldo stok saat ini per outlet. Sumber kebenaran tetap stock_movements; kolom quantity
        // diperbarui dalam transaksi yang sama dengan pergerakannya.
        Schema::create('stock_levels', function (Blueprint $t) {
            $t->id();
            $t->foreignId('outlet_id')->constrained('outlets')->cascadeOnDelete();
            $t->foreignId('stock_item_id')->constrained('stock_items')->cascadeOnDelete();
            $t->decimal('quantity', 12, 2)->default(0);
            $t->decimal('min_quantity', 12, 2)->default(0);
            $t->timestamps();

            $t->unique(['outlet_id', 'stock_item_id']);
        });

        Schema::create('stock_transfers', function (Blueprint $t) {
            $t->id();
            $t->foreignId('from_outlet_id')->constrained('outlets')->restrictOnDelete();
            $t->foreignId('to_outlet_id')->constrained('outlets')->restrictOnDelete();
            $t->string('status', 12)->default('sent'); // sent | received | cancelled
            $t->string('note')->nullable();
            $t->foreignId('sent_by')->nullable()->constrained('employees')->nullOnDelete();
            $t->timestamp('sent_at');
            $t->foreignId('closed_by')->nullable()->constrained('employees')->nullOnDelete(); // penerima / pembatal
            $t->timestamp('closed_at')->nullable();
            $t->timestamps();

            $t->index(['to_outlet_id', 'status']);
        });

        Schema::create('stock_transfer_items', function (Blueprint $t) {
            $t->id();
            $t->foreignId('stock_transfer_id')->constrained('stock_transfers')->cascadeOnDelete();
            $t->foreignId('stock_item_id')->constrained('stock_items')->restrictOnDelete();
            $t->decimal('quantity', 12, 2);
        });

        Schema::create('stock_counts', function (Blueprint $t) {
            $t->id();
            $t->foreignId('outlet_id')->constrained('outlets')->restrictOnDelete();
            $t->date('count_date');
            $t->foreignId('employee_id')->nullable()->constrained('employees')->nullOnDelete();
            $t->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $t->string('note')->nullable();
            $t->timestamps();

            $t->unique(['outlet_id', 'count_date']);
        });

        Schema::create('stock_count_items', function (Blueprint $t) {
            $t->id();
            $t->foreignId('stock_count_id')->constrained('stock_counts')->cascadeOnDelete();
            $t->foreignId('stock_item_id')->constrained('stock_items')->restrictOnDelete();
            $t->decimal('usage_quantity', 12, 2)->default(0);  // pemakaian tercatat sejak opname sebelumnya
            $t->decimal('system_quantity', 12, 2);             // stok menurut catatan
            $t->decimal('physical_quantity', 12, 2);           // hasil hitung fisik
            $t->decimal('difference', 12, 2);                  // fisik − sistem (minus = barang hilang/tidak tercatat)

            $t->unique(['stock_count_id', 'stock_item_id']);
        });

        Schema::create('stock_movements', function (Blueprint $t) {
            $t->id();
            $t->foreignId('outlet_id')->constrained('outlets')->restrictOnDelete();
            $t->foreignId('stock_item_id')->constrained('stock_items')->restrictOnDelete();
            $t->string('type', 15); // in | usage | transfer_out | transfer_in | count | adjustment
            $t->decimal('quantity', 12, 2); // bertanda: + menambah stok, − mengurangi
            $t->date('movement_date');
            $t->foreignId('employee_id')->nullable()->constrained('employees')->nullOnDelete();
            $t->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $t->foreignId('stock_transfer_id')->nullable()->constrained('stock_transfers')->nullOnDelete();
            $t->foreignId('stock_count_id')->nullable()->constrained('stock_counts')->nullOnDelete();
            $t->string('note')->nullable();
            $t->timestamps();

            $t->index(['outlet_id', 'movement_date']);
            $t->index(['stock_item_id', 'type']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('stock_movements');
        Schema::dropIfExists('stock_count_items');
        Schema::dropIfExists('stock_counts');
        Schema::dropIfExists('stock_transfer_items');
        Schema::dropIfExists('stock_transfers');
        Schema::dropIfExists('stock_levels');
        Schema::dropIfExists('stock_items');
    }
};
