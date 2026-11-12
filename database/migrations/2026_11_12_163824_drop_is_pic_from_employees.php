<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * PIC digabung dengan penanggung jawab stok: PIC outlet = karyawan yang ditunjuk sebagai penanggung jawab
 * stok outlet itu (employee_outlet_roles). Tanda is_pic terpisah tidak dipakai lagi.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('employees', function (Blueprint $table) {
            $table->dropColumn('is_pic');
        });
    }

    public function down(): void
    {
        Schema::table('employees', function (Blueprint $table) {
            $table->boolean('is_pic')->default(false)->after('secondary_outlet_id');
        });

        // Pulihkan kira-kira: penanggung jawab stok dianggap PIC.
        DB::table('employees')->whereIn('id', DB::table('employee_outlet_roles')->where('role', 'stock_keeper')->select('employee_id'))
            ->update(['is_pic' => true]);
    }
};
