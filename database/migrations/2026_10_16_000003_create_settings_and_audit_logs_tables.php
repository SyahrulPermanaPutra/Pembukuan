<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('settings', function (Blueprint $t) {
            $t->string('key', 64)->primary();
            $t->text('value')->nullable();
            $t->timestamps();
        });

        // Jejak aksi penting di luar pembukuan (pemetaan tim, approval PIN, visibilitas, dst).
        Schema::create('audit_logs', function (Blueprint $t) {
            $t->id();
            $t->string('actor_type', 20);   // user | employee | system
            $t->unsignedBigInteger('actor_id')->nullable();
            $t->string('actor_label', 100)->nullable();
            $t->string('action', 64);
            $t->string('target', 128)->nullable();
            $t->text('detail')->nullable();
            $t->string('ip', 45)->nullable();
            $t->timestamp('created_at')->useCurrent();

            $t->index('created_at');
        });

        // login_logs sekarang mencatat dua jenis akun: users (web) dan karyawan (employee)
        Schema::table('login_logs', function (Blueprint $t) {
            $t->string('guard', 20)->default('web')->after('id');
            $t->index(['event', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::table('login_logs', function (Blueprint $t) {
            $t->dropIndex(['event', 'created_at']);
            $t->dropColumn('guard');
        });
        Schema::dropIfExists('audit_logs');
        Schema::dropIfExists('settings');
    }
};
