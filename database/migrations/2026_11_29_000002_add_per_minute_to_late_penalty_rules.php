<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Potongan telat per menit: bila per_minute, potongan = amount × menit telat (mis. Rp500/menit).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('late_penalty_rules', function (Blueprint $table) {
            $table->boolean('per_minute')->default(false)->after('amount');
        });
    }

    public function down(): void
    {
        Schema::table('late_penalty_rules', function (Blueprint $table) {
            $table->dropColumn('per_minute');
        });
    }
};
