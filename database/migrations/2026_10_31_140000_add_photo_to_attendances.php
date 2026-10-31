<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Foto selfie sebagai bukti absen. File disimpan di disk ABSENSI_PHOTO_DISK (default: storage/app/private),
 * kolom ini hanya menyimpan path-nya. Dikosongkan otomatis setelah ABSENSI_PHOTO_RETENTION_DAYS hari.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('attendances', function (Blueprint $t) {
            $t->string('photo_path')->nullable()->after('distance_m');
        });
    }

    public function down(): void
    {
        Schema::table('attendances', function (Blueprint $t) {
            $t->dropColumn('photo_path');
        });
    }
};
