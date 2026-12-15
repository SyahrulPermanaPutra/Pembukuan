<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Koreksi stok oleh staff gudang (akun manajer, lini berstasiun) juga dilaporkan ke owner lewat Edit Stok PIC.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('stock_edits', function (Blueprint $t) {
            $t->foreignId('user_id')->nullable()->after('employee_id')->constrained()->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('stock_edits', function (Blueprint $t) {
            $t->dropConstrainedForeignId('user_id');
        });
    }
};
