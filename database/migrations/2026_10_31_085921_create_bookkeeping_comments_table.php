<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Komentar owner / manajer pada rekap pembukuan (hanya di panel, tidak terlihat karyawan).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('bookkeeping_comments', function (Blueprint $t) {
            $t->id();
            $t->foreignId('bookkeeping_entry_id')->constrained('bookkeeping_entries')->cascadeOnDelete();
            $t->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $t->text('body');
            $t->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('bookkeeping_comments');
    }
};
