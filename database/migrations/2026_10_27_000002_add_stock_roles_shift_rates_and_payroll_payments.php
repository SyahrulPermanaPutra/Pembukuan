<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Kontrol tambahan hasil review:
 *  - employee_outlet_roles : siapa yang bertanggung jawab atas stok outlet tertentu
 *  - stock_movements.outlet_shift_id : pergerakan stok bisa ditelusuri ke shift
 *  - shift_rates           : upah per shift dengan tanggal berlaku (upah baru tidak mengubah bulan lalu)
 *  - payroll_payments      : snapshot gaji yang sudah dibayar; rentangnya mengunci rekap pembukuan
 *  - schedule_slots        : menghapus shift tidak lagi ikut menghapus jadwal
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('employee_outlet_roles', function (Blueprint $t) {
            $t->id();
            $t->foreignId('employee_id')->constrained('employees')->cascadeOnDelete();
            $t->foreignId('outlet_id')->constrained('outlets')->cascadeOnDelete();
            $t->string('role', 30); // stock_keeper
            $t->timestamps();

            $t->unique(['employee_id', 'outlet_id', 'role']);
        });

        Schema::table('stock_movements', function (Blueprint $t) {
            $t->foreignId('outlet_shift_id')->nullable()->after('movement_date')->constrained('outlet_shifts')->nullOnDelete();
        });

        Schema::create('shift_rates', function (Blueprint $t) {
            $t->id();
            $t->unsignedInteger('amount');
            $t->date('effective_from')->unique();
            $t->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
        });

        Schema::create('payroll_payments', function (Blueprint $t) {
            $t->id();
            $t->foreignId('employee_id')->constrained('employees')->restrictOnDelete();
            $t->date('period_start');
            $t->date('period_end');
            $t->unsignedSmallInteger('shift_count');
            $t->unsignedBigInteger('shift_pay');
            $t->unsignedBigInteger('bonus_total');
            $t->unsignedBigInteger('total');
            $t->json('details'); // rincian upah per tarif & bonus per shift saat dibayar
            $t->timestamp('paid_at');
            $t->foreignId('paid_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();

            $t->unique(['employee_id', 'period_start', 'period_end']);
            $t->index(['period_start', 'period_end']);
        });

        Schema::table('schedule_slots', function (Blueprint $t) {
            $t->dropForeign(['outlet_shift_id']);
            $t->foreign('outlet_shift_id')->references('id')->on('outlet_shifts')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('schedule_slots', function (Blueprint $t) {
            $t->dropForeign(['outlet_shift_id']);
            $t->foreign('outlet_shift_id')->references('id')->on('outlet_shifts')->cascadeOnDelete();
        });
        Schema::dropIfExists('payroll_payments');
        Schema::dropIfExists('shift_rates');
        Schema::table('stock_movements', function (Blueprint $t) {
            $t->dropConstrainedForeignId('outlet_shift_id');
        });
        Schema::dropIfExists('employee_outlet_roles');
    }
};
