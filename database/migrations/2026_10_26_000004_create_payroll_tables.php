<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Modul Gaji: upah per shift dari petugas rekap pembukuan + bonus omset bertingkat per shift.
 * Gaji dihitung langsung (tidak disimpan); upah per shift diatur di tabel settings.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('employees', function (Blueprint $t) {
            $t->string('employee_number', 30)->nullable()->unique()->after('code'); // NIP di slip
            $t->string('position', 100)->nullable()->after('name');                // jabatan di slip
        });

        // Bonus per orang per shift bila total transaksi shift >= min_sales dan selisih tidak minus.
        Schema::create('bonus_tiers', function (Blueprint $t) {
            $t->id();
            $t->foreignId('outlet_id')->nullable()->constrained('outlets')->cascadeOnDelete(); // null = semua outlet
            $t->unsignedBigInteger('min_sales');
            $t->unsignedInteger('amount');
            $t->boolean('is_active')->default(true);
            $t->timestamps();

            $t->index(['outlet_id', 'min_sales']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('bonus_tiers');
        Schema::table('employees', function (Blueprint $t) {
            $t->dropUnique(['employee_number']);
            $t->dropColumn(['employee_number', 'position']);
        });
    }
};
