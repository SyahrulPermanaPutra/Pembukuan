<?php

use App\Enums\OutletRole;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * - Role "backup" karyawan dihapus: penempatan jadwal kini tim utama → tim sekunder → tim lain.
 * - Penanggung jawab stok hanya boleh dipilih dari karyawan PIC: tugas stok milik karyawan
 *   non-PIC dilepas (dicatat di audit_logs).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('employees', function (Blueprint $t) {
            $t->dropColumn('is_backup');
        });

        $nonPicKeepers = DB::table('employee_outlet_roles')
            ->join('employees', 'employees.id', '=', 'employee_outlet_roles.employee_id')
            ->where('employee_outlet_roles.role', OutletRole::StockKeeper->value)
            ->where('employees.is_pic', false)
            ->get(['employee_outlet_roles.id', 'employees.code']);

        if ($nonPicKeepers->isNotEmpty()) {
            DB::table('employee_outlet_roles')->whereIn('id', $nonPicKeepers->pluck('id'))->delete();
            DB::table('audit_logs')->insert([
                'actor_type' => 'system',
                'action' => 'stock_keeper_removed',
                'target' => 'employee_outlet_roles',
                'detail' => 'Bukan PIC, tugas stok dilepas: '.$nonPicKeepers->pluck('code')->unique()->implode(', '),
                'created_at' => now(),
            ]);
        }
    }

    public function down(): void
    {
        Schema::table('employees', function (Blueprint $t) {
            $t->boolean('is_backup')->default(false)->after('secondary_outlet_id');
        });
    }
};
