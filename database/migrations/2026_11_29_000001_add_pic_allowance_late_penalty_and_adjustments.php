<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Komponen gaji tambahan:
 *  - outlets.pic_allowance      : tunjangan tetap per periode gaji untuk tiap PIC (penanggung jawab stok) outlet itu
 *  - late_penalty_rules         : tingkat potongan telat (per absen masuk, satu tingkat tertinggi yang tercapai)
 *  - payroll_adjustments        : bonus / potongan manual per karyawan (mis. bonus performa dari owner)
 *  - payroll_payments           : snapshot ketiga komponen di atas
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('outlets', function (Blueprint $table) {
            $table->unsignedInteger('pic_allowance')->default(0)->after('leave_quota_per_day');
        });

        Schema::create('late_penalty_rules', function (Blueprint $table) {
            $table->id();
            $table->unsignedSmallInteger('min_minutes')->unique();
            $table->unsignedInteger('amount');
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('payroll_adjustments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('employee_id')->constrained()->restrictOnDelete();
            $table->date('date');
            $table->string('type', 20); // bonus | deduction
            $table->unsignedInteger('amount');
            $table->string('note', 255);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['date', 'employee_id']);
        });

        Schema::table('payroll_payments', function (Blueprint $table) {
            $table->unsignedInteger('pic_allowance')->default(0)->after('bonus_total');
            $table->unsignedInteger('late_deduction')->default(0)->after('pic_allowance');
            $table->integer('adjustment_total')->default(0)->after('late_deduction');
        });
    }

    public function down(): void
    {
        Schema::table('payroll_payments', function (Blueprint $table) {
            $table->dropColumn(['pic_allowance', 'late_deduction', 'adjustment_total']);
        });
        Schema::dropIfExists('payroll_adjustments');
        Schema::dropIfExists('late_penalty_rules');
        Schema::table('outlets', function (Blueprint $table) {
            $table->dropColumn('pic_allowance');
        });
    }
};
