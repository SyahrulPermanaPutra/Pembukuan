<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Aturan gaji per karyawan + PIC penerima tunjangan per outlet:
 *  - employees.meal_allowance_per_shift : uang makan/transport per shift khusus karyawan ini (null = bawaan Setting)
 *  - employees.monthly_salary/_days_off  : gaji bulanan dengan jatah libur; masuk >= hari periode − jatah → gaji bulanan
 *                                          + shift kelebihan × upah shift, selain itu upah per shift biasa
 *  - employees.fixed_allowance(+_label)  : tunjangan tetap per periode gaji (mis. PIC semua outlet)
 *  - outlets.pic_employee_id             : karyawan yang menerima tunjangan PIC outlet (terpisah dari akses stok)
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('employees', function (Blueprint $table) {
            $table->unsignedInteger('meal_allowance_per_shift')->nullable()->after('is_fulltime');
            $table->unsignedInteger('monthly_salary')->nullable()->after('meal_allowance_per_shift');
            $table->unsignedTinyInteger('monthly_days_off')->default(3)->after('monthly_salary');
            $table->unsignedInteger('fixed_allowance')->nullable()->after('monthly_days_off');
            $table->string('fixed_allowance_label', 100)->nullable()->after('fixed_allowance');
        });

        Schema::table('outlets', function (Blueprint $table) {
            $table->foreignId('pic_employee_id')->nullable()->after('pic_allowance')->constrained('employees')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('outlets', function (Blueprint $table) {
            $table->dropConstrainedForeignId('pic_employee_id');
        });
        Schema::table('employees', function (Blueprint $table) {
            $table->dropColumn(['meal_allowance_per_shift', 'monthly_salary', 'monthly_days_off', 'fixed_allowance', 'fixed_allowance_label']);
        });
    }
};
