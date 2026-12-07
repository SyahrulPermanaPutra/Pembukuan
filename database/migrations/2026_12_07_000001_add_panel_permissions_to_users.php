<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Batas akses manajer yang diatur admin: halaman panel yang boleh dibuka dan lini bisnis yang boleh dipilih.
 * null = semua (akun lama tetap seperti sebelumnya). Admin selalu bebas.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->json('panel_pages')->nullable()->after('role');
            $table->json('business_line_ids')->nullable()->after('panel_pages');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn(['panel_pages', 'business_line_ids']);
        });
    }
};
