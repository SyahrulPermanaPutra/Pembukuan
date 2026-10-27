<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Hasil tinjauan admin (diterima / ditolak + catatan) dan koreksi jam absen oleh admin.
 * Jam asli dari HP disimpan di original_recorded_at saat pertama kali dikoreksi.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('attendances', function (Blueprint $t) {
            $t->string('review_status', 10)->nullable()->after('flag_reason'); // null = belum/tidak perlu ditinjau
            $t->string('review_note')->nullable()->after('reviewed_at');
            $t->timestamp('original_recorded_at')->nullable()->after('recorded_at');
            $t->foreignId('corrected_by')->nullable()->after('review_note')->constrained('users')->nullOnDelete();
            $t->timestamp('corrected_at')->nullable()->after('corrected_by');
            $t->string('correction_note')->nullable()->after('corrected_at');
        });
    }

    public function down(): void
    {
        Schema::table('attendances', function (Blueprint $t) {
            $t->dropConstrainedForeignId('corrected_by');
            $t->dropColumn(['review_status', 'review_note', 'original_recorded_at', 'corrected_at', 'correction_note']);
        });
    }
};
