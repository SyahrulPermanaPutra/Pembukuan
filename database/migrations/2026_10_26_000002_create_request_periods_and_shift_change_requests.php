<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Jendela waktu karyawan boleh mengisi request untuk satu bulan jadwal.
        Schema::create('request_periods', function (Blueprint $t) {
            $t->id();
            $t->unsignedSmallInteger('year');
            $t->unsignedTinyInteger('month');
            $t->dateTime('opens_at');
            $t->dateTime('closes_at');
            $t->string('note')->nullable();
            $t->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();

            $t->unique(['year', 'month']);
        });

        // Perubahan jadwal di luar jendela request: diajukan karyawan, diputuskan admin/PIC.
        Schema::create('shift_change_requests', function (Blueprint $t) {
            $t->id();
            $t->foreignId('employee_id')->constrained('employees')->cascadeOnDelete();
            $t->date('date');
            $t->string('requested_shift', 20);          // pagi | middle | sore | libur
            $t->string('reason', 255);
            $t->string('status', 10)->default('pending'); // pending | approved | rejected | cancelled
            $t->foreignId('substitute_employee_id')->nullable()->constrained('employees')->nullOnDelete();
            $t->string('decided_by_type', 20)->nullable(); // user | employee (PIC)
            $t->unsignedBigInteger('decided_by_id')->nullable();
            $t->string('decision_note')->nullable();
            $t->timestamp('decided_at')->nullable();
            $t->timestamps();

            $t->index(['status', 'date']);
            $t->index(['employee_id', 'date']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('shift_change_requests');
        Schema::dropIfExists('request_periods');
    }
};
