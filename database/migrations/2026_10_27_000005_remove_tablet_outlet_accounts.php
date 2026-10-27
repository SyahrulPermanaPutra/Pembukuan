<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Tablet outlet (/input, akun role "outlet") dihapus: rekap kini selalu diisi karyawan dari HP.
 * - akun tablet beserta sesinya dihapus (rekap lama tetap ada; kolom created_by menjadi null,
 *   jejaknya tetap di audit_logs)
 * - users.outlet_id tidak dipakai lagi
 * - peran default akun baru = admin
 */
return new class extends Migration
{
    public function up(): void
    {
        $tablets = DB::table('users')->where('role', 'outlet')->get(['id', 'username']);
        if ($tablets->isNotEmpty()) {
            DB::table('sessions')->whereIn('user_id', $tablets->pluck('id'))->delete();
            DB::table('users')->whereIn('id', $tablets->pluck('id'))->delete();
            DB::table('audit_logs')->insert([
                'actor_type' => 'system',
                'action' => 'tablet_accounts_removed',
                'target' => 'users',
                'detail' => 'Akun tablet outlet dihapus: '.$tablets->pluck('username')->implode(', '),
                'created_at' => now(),
            ]);
        }

        Schema::table('users', function (Blueprint $t) {
            $t->dropConstrainedForeignId('outlet_id');
        });
        Schema::table('users', function (Blueprint $t) {
            $t->string('role', 20)->default('admin')->change();
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $t) {
            $t->string('role', 20)->default('outlet')->change();
            $t->foreignId('outlet_id')->nullable()->after('role')->constrained('outlets')->nullOnDelete();
        });
    }
};
