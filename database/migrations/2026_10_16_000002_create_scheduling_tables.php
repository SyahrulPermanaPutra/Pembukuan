<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Tabel modul Jadwal (port dari aplikasi Flask jadwal-app).
 */
return new class extends Migration
{
    public function up(): void
    {
        // Konfigurasi shift per outlet (dulu: shifts_config)
        Schema::create('outlet_shifts', function (Blueprint $t) {
            $t->id();
            $t->foreignId('outlet_id')->constrained('outlets')->cascadeOnDelete();
            $t->string('name', 20);          // pagi | sore | middle | custom
            $t->string('label', 50);         // "Shift Pagi"
            $t->time('start_time');
            $t->time('end_time');
            $t->unsignedTinyInteger('capacity')->default(2);
            $t->string('fill_mode', 20)->default('request'); // request | auto_flex
            $t->unsignedTinyInteger('sort_order')->default(0);
            $t->timestamps();

            $t->unique(['outlet_id', 'name']);
        });

        // Request shift karyawan per tanggal (dulu: requests). shift = 'libur' berarti minta libur.
        // created_at = waktu pengajuan, dipakai untuk antrean kuota libur (siapa cepat dia dapat).
        Schema::create('shift_requests', function (Blueprint $t) {
            $t->id();
            $t->foreignId('employee_id')->constrained('employees')->cascadeOnDelete();
            $t->date('date');
            $t->string('shift', 20);
            $t->timestamps();

            $t->unique(['employee_id', 'date']);
            $t->index('date');
        });

        // Hasil jadwal: satu baris = satu slot orang di (outlet, tanggal, shift). (dulu: schedule)
        Schema::create('schedule_slots', function (Blueprint $t) {
            $t->id();
            $t->foreignId('outlet_id')->constrained('outlets')->cascadeOnDelete();
            $t->date('date');
            $t->string('shift', 20);
            $t->foreignId('employee_id')->nullable()->constrained('employees')->nullOnDelete();
            $t->string('status', 10)->default('filled'); // filled | empty
            $t->string('note')->nullable();
            $t->string('adjusted_by', 50)->nullable();    // null = hasil generate; 'admin' / 'sistem (request dadakan)'
            $t->timestamps();

            $t->index(['date', 'outlet_id']);
            $t->index(['employee_id', 'date']);
        });

        // Catatan generate, request dadakan, edit admin (dulu: generation_notes)
        Schema::create('schedule_notes', function (Blueprint $t) {
            $t->id();
            $t->date('date');
            $t->foreignId('outlet_id')->nullable()->constrained('outlets')->cascadeOnDelete();
            $t->foreignId('employee_id')->nullable()->constrained('employees')->cascadeOnDelete();
            $t->string('type', 30);
            $t->string('message');
            $t->timestamp('created_at')->useCurrent();

            $t->index(['date', 'type']);
        });

        Schema::create('schedule_visibilities', function (Blueprint $t) {
            $t->id();
            $t->unsignedSmallInteger('year');
            $t->unsignedTinyInteger('month');
            $t->string('mode', 10)->default('full'); // full | range | hidden
            $t->date('date_from')->nullable();
            $t->date('date_to')->nullable();
            $t->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();

            $t->unique(['year', 'month']);
        });

        // Pengajuan ganti PIN karyawan, aktif setelah disetujui admin
        Schema::create('pin_change_requests', function (Blueprint $t) {
            $t->id();
            $t->foreignId('employee_id')->constrained('employees')->cascadeOnDelete();
            $t->string('new_pin_hash');
            $t->string('status', 10)->default('pending');
            $t->timestamp('decided_at')->nullable();
            $t->foreignId('decided_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
        });

        // Jadwal kuliah karyawan (KRS) supaya generate menghindari bentrok
        Schema::create('krs_entries', function (Blueprint $t) {
            $t->id();
            $t->foreignId('employee_id')->constrained('employees')->cascadeOnDelete();
            $t->unsignedTinyInteger('day_of_week'); // ISO: 1 = Senin ... 7 = Minggu
            $t->time('start_time');
            $t->time('end_time');
            $t->string('course', 100)->nullable();
            $t->timestamps();

            $t->index(['employee_id', 'day_of_week']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('krs_entries');
        Schema::dropIfExists('pin_change_requests');
        Schema::dropIfExists('schedule_visibilities');
        Schema::dropIfExists('schedule_notes');
        Schema::dropIfExists('schedule_slots');
        Schema::dropIfExists('shift_requests');
        Schema::dropIfExists('outlet_shifts');
    }
};
