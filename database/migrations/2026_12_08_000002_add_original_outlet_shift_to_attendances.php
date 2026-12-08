<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Admin bisa memperbaiki absen karyawan yang salah pilih shift (AttendanceReview::fixWrongShift).
 * Shift yang dipilih karyawan disimpan di sini supaya tetap terlihat (panel, portal, slip).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('attendances', function (Blueprint $table) {
            $table->foreignId('original_outlet_shift_id')->nullable()->after('outlet_shift_id')->constrained('outlet_shifts')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('attendances', function (Blueprint $table) {
            $table->dropConstrainedForeignId('original_outlet_shift_id');
        });
    }
};
