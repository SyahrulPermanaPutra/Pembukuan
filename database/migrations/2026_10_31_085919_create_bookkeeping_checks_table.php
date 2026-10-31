<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Krosscek manajer per bagian rekap (transaksi, tiap jenis penerimaan, petugas).
 * Satu baris = satu bagian yang sudah dinyatakan cocok.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('bookkeeping_checks', function (Blueprint $t) {
            $t->id();
            $t->foreignId('bookkeeping_entry_id')->constrained('bookkeeping_entries')->cascadeOnDelete();
            $t->string('section', 30);
            $t->foreignId('checked_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamp('checked_at');

            $t->unique(['bookkeeping_entry_id', 'section']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('bookkeeping_checks');
    }
};
