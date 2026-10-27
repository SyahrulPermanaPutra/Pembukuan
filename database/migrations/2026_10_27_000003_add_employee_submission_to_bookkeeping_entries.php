<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Rekap pembukuan kini dikirim karyawan dari HP sendiri (portal karyawan):
 * simpan siapa yang mengirim dan posisi HP saat itu (dicek terhadap geofence outlet).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('bookkeeping_entries', function (Blueprint $t) {
            $t->foreignId('submitted_by_employee_id')->nullable()->after('created_by')->constrained('employees')->nullOnDelete();
            $t->decimal('latitude', 10, 7)->nullable()->after('submitted_by_employee_id');
            $t->decimal('longitude', 10, 7)->nullable()->after('latitude');
            $t->unsignedInteger('distance_m')->nullable()->after('longitude'); // jarak ke titik outlet saat dikirim
        });
    }

    public function down(): void
    {
        Schema::table('bookkeeping_entries', function (Blueprint $t) {
            $t->dropConstrainedForeignId('submitted_by_employee_id');
            $t->dropColumn(['latitude', 'longitude', 'distance_m']);
        });
    }
};
