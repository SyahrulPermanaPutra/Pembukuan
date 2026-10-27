<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Tandai akun yang masih memakai password/PIN bawaan seeder. Tanda otomatis hilang saat
 * password/PIN diganti (lihat booted() di model User & Employee), dan selama masih ada
 * panel admin menampilkan peringatan.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $t) {
            $t->boolean('password_is_default')->default(false)->after('password');
        });

        Schema::table('employees', function (Blueprint $t) {
            $t->boolean('pin_is_default')->default(false)->after('pin');
        });
    }

    public function down(): void
    {
        Schema::table('users', fn (Blueprint $t) => $t->dropColumn('password_is_default'));
        Schema::table('employees', fn (Blueprint $t) => $t->dropColumn('pin_is_default'));
    }
};
