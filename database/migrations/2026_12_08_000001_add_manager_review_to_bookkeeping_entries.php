<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Alur tinjau rekap: karyawan kirim (perlu ditinjau) -> manajer krosscek QRIS & online food, catat selisih,
 * tekan "Selesai ditinjau" -> owner "Setujui" (tanda tinjau mati, shift masuk gaji).
 * - qris_note: catatan manajer untuk QRIS (melengkapi catatan GoFood/GrabFood/ShopeeFood).
 * - manager_reviewed_by/at: manajer menyatakan rekap selesai ditinjau.
 * - Centang krosscek kini hanya QRIS + online food; komentar pembukuan dihapus.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('bookkeeping_entries', function (Blueprint $table) {
            $table->string('qris_note')->nullable()->after('tf_pesanan');
            $table->foreignId('manager_reviewed_by')->nullable()->after('warning_reason')->constrained('users')->nullOnDelete();
            $table->timestamp('manager_reviewed_at')->nullable()->after('manager_reviewed_by');
        });

        DB::table('bookkeeping_checks')->whereNotIn('section', ['qris', 'gofood', 'grabfood', 'spfood'])->delete();

        Schema::dropIfExists('bookkeeping_comments');
    }

    public function down(): void
    {
        Schema::create('bookkeeping_comments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('bookkeeping_entry_id')->constrained('bookkeeping_entries')->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->text('body');
            $table->timestamps();
        });

        Schema::table('bookkeeping_entries', function (Blueprint $table) {
            $table->dropConstrainedForeignId('manager_reviewed_by');
            $table->dropColumn(['qris_note', 'manager_reviewed_at']);
        });
    }
};
