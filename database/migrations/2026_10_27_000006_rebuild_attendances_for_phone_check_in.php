<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Absensi dari HP karyawan (tanpa QR/tablet): absen masuk & pulang per shift, posisi HP dicek
 * terhadap titik + radius outlet. Tabel fondasi lama (kolom qr_window) belum pernah diisi,
 * jadi dibangun ulang dengan kunci per (karyawan, tanggal kerja, shift outlet, jenis).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (DB::table('attendances')->exists()) {
            throw new RuntimeException('Tabel attendances sudah berisi data; migrasi ini hanya untuk tabel fondasi yang masih kosong.');
        }
        Schema::drop('attendances');

        Schema::create('attendances', function (Blueprint $t) {
            $t->id();
            $t->foreignId('employee_id')->constrained('employees')->restrictOnDelete();
            $t->foreignId('outlet_id')->constrained('outlets')->restrictOnDelete();
            $t->foreignId('outlet_shift_id')->constrained('outlet_shifts')->restrictOnDelete();
            $t->date('work_date');                                  // tanggal shift dimulai
            $t->foreignId('schedule_slot_id')->nullable()->constrained('schedule_slots')->nullOnDelete(); // null = tidak terjadwal
            $t->string('type', 10);                                 // check_in | check_out
            $t->timestamp('recorded_at');
            $t->unsignedSmallInteger('late_minutes')->nullable();   // masuk: menit terlambat dari jam mulai
            $t->unsignedSmallInteger('early_minutes')->nullable();  // pulang: menit lebih awal dari jam selesai
            $t->decimal('latitude', 10, 7)->nullable();
            $t->decimal('longitude', 10, 7)->nullable();
            $t->unsignedSmallInteger('accuracy_m')->nullable();
            $t->unsignedInteger('distance_m')->nullable();
            $t->boolean('is_flagged')->default(false);              // perlu ditinjau admin
            $t->string('flag_reason')->nullable();
            $t->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamp('reviewed_at')->nullable();
            $t->string('ip', 45)->nullable();
            $t->string('user_agent')->nullable();
            $t->timestamps();

            $t->unique(['employee_id', 'work_date', 'outlet_shift_id', 'type'], 'attendances_once_per_shift');
            $t->index(['outlet_id', 'work_date']);
            $t->index(['work_date', 'type']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('attendances');

        Schema::create('attendances', function (Blueprint $t) {
            $t->id();
            $t->foreignId('employee_id')->constrained('employees')->cascadeOnDelete();
            $t->foreignId('outlet_id')->constrained('outlets')->restrictOnDelete();
            $t->foreignId('schedule_slot_id')->nullable()->constrained('schedule_slots')->nullOnDelete();
            $t->string('type', 10);
            $t->timestamp('recorded_at');
            $t->decimal('latitude', 10, 7)->nullable();
            $t->decimal('longitude', 10, 7)->nullable();
            $t->unsignedSmallInteger('accuracy_m')->nullable();
            $t->unsignedInteger('distance_m')->nullable();
            $t->unsignedBigInteger('qr_window')->nullable();
            $t->boolean('is_flagged')->default(false);
            $t->string('flag_reason')->nullable();
            $t->string('ip', 45)->nullable();
            $t->string('user_agent')->nullable();
            $t->timestamps();

            $t->index(['employee_id', 'recorded_at']);
            $t->index(['outlet_id', 'recorded_at']);
            $t->unique(['employee_id', 'type', 'qr_window']);
        });
    }
};
