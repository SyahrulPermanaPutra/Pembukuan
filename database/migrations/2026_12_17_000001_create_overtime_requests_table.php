<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Lembur dadakan di lokasi (lini dengan absen pulang): karyawan mencentang "Saya lembur" saat absen pulang,
 * memilih owner/manajer yang menyuruh + alasan. Owner menyetujui/menolak; yang disetujui masuk gaji.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('overtime_requests', function (Blueprint $t) {
            $t->id();
            $t->foreignId('attendance_id')->unique()->constrained()->cascadeOnDelete(); // absen pulang
            $t->foreignId('employee_id')->constrained()->restrictOnDelete();
            $t->foreignId('outlet_id')->constrained()->restrictOnDelete();
            $t->foreignId('outlet_shift_id')->constrained()->restrictOnDelete();
            $t->date('work_date');
            $t->unsignedSmallInteger('minutes'); // jam pulang − jam selesai shift
            $t->foreignId('ordered_by')->constrained('users')->restrictOnDelete();
            $t->string('reason', 500);
            $t->string('status', 10)->default('pending'); // pending | approved | rejected
            $t->unsignedSmallInteger('approved_minutes')->nullable();
            $t->foreignId('decided_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamp('decided_at')->nullable();
            $t->string('decision_note', 500)->nullable();
            $t->timestamps();
            $t->index(['status', 'work_date']);
            $t->index(['employee_id', 'work_date']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('overtime_requests');
    }
};
