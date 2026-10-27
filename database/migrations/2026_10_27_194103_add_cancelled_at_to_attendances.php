<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Absen masuk yang dibatalkan karyawan sendiri (salah pilih outlet). Tetap disimpan tetapi diabaikan.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('attendances', function (Blueprint $t) {
            $t->timestamp('cancelled_at')->nullable()->after('correction_note');
        });
    }

    public function down(): void
    {
        Schema::table('attendances', function (Blueprint $t) {
            $t->dropColumn('cancelled_at');
        });
    }
};
