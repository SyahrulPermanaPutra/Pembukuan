<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('outlets', function (Blueprint $t) {
            $t->id();
            $t->string('name');
            $t->string('code')->unique();
            $t->boolean('is_active')->default(true);
            $t->timestamps();
        });

        // Perluasan tabel users bawaan Laravel
        Schema::table('users', function (Blueprint $t) {
            $t->string('username')->nullable()->unique()->after('name');
            $t->string('role', 20)->default('outlet')->after('password'); // admin | outlet
            $t->foreignId('outlet_id')->nullable()->after('role')->constrained('outlets')->nullOnDelete();
            $t->boolean('is_active')->default(true)->after('outlet_id');
        });

        Schema::create('employees', function (Blueprint $t) {
            $t->id();
            $t->foreignId('outlet_id')->constrained('outlets')->cascadeOnDelete();
            $t->string('name');
            $t->boolean('is_active')->default(true);
            $t->timestamps();
        });

        Schema::create('bookkeeping_entries', function (Blueprint $t) {
            $t->id();
            $t->foreignId('outlet_id')->constrained('outlets')->restrictOnDelete();
            $t->date('entry_date');
            $t->unsignedTinyInteger('shift'); // 1 | 2
            $t->foreignId('employee_id')->nullable()->constrained('employees')->nullOnDelete();
            $t->time('start_time')->nullable();
            $t->time('end_time')->nullable();
            // Semua nominal disimpan sebagai rupiah bulat (tanpa desimal)
            $t->unsignedBigInteger('transaksi')->default(0);
            $t->unsignedBigInteger('cash')->default(0);
            $t->unsignedBigInteger('qris')->default(0);
            $t->unsignedBigInteger('gofood')->default(0);
            $t->unsignedBigInteger('grabfood')->default(0);
            $t->unsignedBigInteger('spfood')->default(0);
            $t->unsignedBigInteger('tf_pesanan')->default(0);
            $t->bigInteger('selisih')->default(0); // dihitung server
            $t->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();

            $t->unique(['outlet_id', 'entry_date', 'shift']);
            $t->index('entry_date');
        });

        Schema::create('entry_audits', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('entry_id')->nullable()->index(); // tanpa FK agar jejak tetap ada
            $t->unsignedBigInteger('user_id')->nullable();
            $t->string('action', 20); // created | updated | deleted
            $t->json('old_values')->nullable();
            $t->json('new_values')->nullable();
            $t->string('ip', 45)->nullable();
            $t->string('user_agent', 255)->nullable();
            $t->timestamp('created_at')->useCurrent();
        });

        Schema::create('login_logs', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('user_id')->nullable();
            $t->string('username')->nullable();
            $t->string('event', 30); // login_success | login_failed | logout | session_expired
            $t->string('ip', 45)->nullable();
            $t->string('user_agent', 255)->nullable();
            $t->timestamp('created_at')->useCurrent();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('login_logs');
        Schema::dropIfExists('entry_audits');
        Schema::dropIfExists('bookkeeping_entries');
        Schema::dropIfExists('employees');
        Schema::table('users', function (Blueprint $t) {
            $t->dropConstrainedForeignId('outlet_id');
            $t->dropColumn(['username', 'role', 'is_active']);
        });
        Schema::dropIfExists('outlets');
    }
};
