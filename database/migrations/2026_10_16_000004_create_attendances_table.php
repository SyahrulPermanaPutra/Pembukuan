<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Fondasi modul Absensi: karyawan scan QR dinamis yang tampil di tablet outlet,
 * lalu posisi GPS-nya diverifikasi terhadap geofence outlet.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('attendances', function (Blueprint $t) {
            $t->id();
            $t->foreignId('employee_id')->constrained('employees')->cascadeOnDelete();
            $t->foreignId('outlet_id')->constrained('outlets')->restrictOnDelete();
            $t->foreignId('schedule_slot_id')->nullable()->constrained('schedule_slots')->nullOnDelete();
            $t->string('type', 10);                    // check_in | check_out
            $t->timestamp('recorded_at');
            $t->decimal('latitude', 10, 7)->nullable();
            $t->decimal('longitude', 10, 7)->nullable();
            $t->unsignedSmallInteger('accuracy_m')->nullable();
            $t->unsignedInteger('distance_m')->nullable();
            $t->unsignedBigInteger('qr_window')->nullable(); // jendela waktu token QR yang dipakai
            $t->boolean('is_flagged')->default(false);       // butuh tinjauan admin
            $t->string('flag_reason')->nullable();
            $t->string('ip', 45)->nullable();
            $t->string('user_agent')->nullable();
            $t->timestamps();

            $t->index(['employee_id', 'recorded_at']);
            $t->index(['outlet_id', 'recorded_at']);
            // Satu jendela QR hanya boleh dipakai sekali per karyawan per jenis (anti replay)
            $t->unique(['employee_id', 'type', 'qr_window']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('attendances');
    }
};
