<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Integrasi POS XenPOS: outlet dipetakan ke ID outlet di POS, dan rekap mencatat kapan
 * total transaksinya diambil dari POS (null = diketik manual).
 */
return new class extends Migration
{
    /** @var array<string, int> kode outlet => ID outlet di XenPOS (dicek 12 Nov 2026) */
    private const KNOWN_POS_OUTLETS = ['keputih' => 2, 'ketintang' => 6, 'merr' => 9, 'ngagel' => 11];

    public function up(): void
    {
        Schema::table('outlets', function (Blueprint $table) {
            $table->unsignedInteger('pos_outlet_id')->nullable()->unique()->after('code');
        });

        Schema::table('bookkeeping_entries', function (Blueprint $table) {
            $table->timestamp('pos_synced_at')->nullable()->after('selisih');
            $table->unsignedInteger('pos_transaction_count')->nullable()->after('pos_synced_at');
        });

        foreach (self::KNOWN_POS_OUTLETS as $code => $posId) {
            DB::table('outlets')->where('code', $code)->update(['pos_outlet_id' => $posId]);
        }
    }

    public function down(): void
    {
        Schema::table('bookkeeping_entries', function (Blueprint $table) {
            $table->dropColumn(['pos_synced_at', 'pos_transaction_count']);
        });

        Schema::table('outlets', function (Blueprint $table) {
            $table->dropUnique(['pos_outlet_id']);
            $table->dropColumn('pos_outlet_id');
        });
    }
};
