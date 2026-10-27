<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * Menyatukan master data Kasir & Jadwal:
 * - outlets mendapat info lokasi (dipakai Jadwal untuk jarak & Absensi untuk geofence)
 * - employees menjadi satu tabel karyawan untuk semua modul (kode + PIN, tim, biodata)
 *
 * Arti kolom employees.outlet_id berubah menjadi "outlet tetap karyawan fulltime".
 * Penempatan karyawan parttime ditentukan oleh team_outlet_id (pemetaan tim).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('outlets', function (Blueprint $t) {
            $t->string('address')->nullable()->after('code');
            $t->string('phone', 30)->nullable()->after('address');
            $t->string('opening_hours', 100)->nullable()->after('phone');
            $t->decimal('latitude', 10, 7)->nullable()->after('opening_hours');
            $t->decimal('longitude', 10, 7)->nullable()->after('latitude');
            $t->unsignedSmallInteger('geofence_radius_m')->nullable()->after('longitude');
            $t->unsignedSmallInteger('sort_order')->default(0)->after('geofence_radius_m');
        });

        Schema::table('employees', function (Blueprint $t) {
            $t->dropForeign(['outlet_id']);
        });

        Schema::table('employees', function (Blueprint $t) {
            $t->foreignId('outlet_id')->nullable()->change();
            $t->foreign('outlet_id')->references('id')->on('outlets')->nullOnDelete();

            $t->string('code', 16)->nullable()->after('id');
            $t->string('pin')->nullable()->after('name');
            $t->rememberToken()->after('pin');
            $t->boolean('is_fulltime')->default(false)->after('outlet_id');
            $t->foreignId('team_outlet_id')->nullable()->after('is_fulltime')->constrained('outlets')->nullOnDelete();
            $t->foreignId('secondary_outlet_id')->nullable()->after('team_outlet_id')->constrained('outlets')->nullOnDelete();
            $t->boolean('is_backup')->default(false)->after('secondary_outlet_id');
            $t->boolean('is_pic')->default(false)->after('is_backup');
            $t->string('birth_place', 100)->nullable();
            $t->date('birth_date')->nullable();
            $t->string('domicile')->nullable();
            $t->string('phone', 30)->nullable();
            $t->string('email')->nullable();
            $t->decimal('latitude', 10, 7)->nullable();
            $t->decimal('longitude', 10, 7)->nullable();
            $t->timestamp('locked_until')->nullable();
        });

        // Karyawan kasir lama hanya punya nama + outlet. Jadikan nama sebagai kode,
        // dan outlet lamanya sebagai tim utama (bukan outlet tetap fulltime).
        $used = [];
        foreach (DB::table('employees')->orderBy('id')->get(['id', 'name', 'outlet_id']) as $e) {
            $code = Str::of($e->name)->upper()->replaceMatches('/[^A-Z0-9\-]/', '')->limit(12, '')->value() ?: 'EMP';
            if (isset($used[$code])) {
                $code = Str::limit($code, 10, '').'-'.$e->id;
            }
            $used[$code] = true;

            DB::table('employees')->where('id', $e->id)->update([
                'code' => $code,
                'team_outlet_id' => $e->outlet_id,
                'outlet_id' => null,
            ]);
        }

        Schema::table('employees', function (Blueprint $t) {
            $t->string('code', 16)->nullable(false)->change();
            $t->unique('code');
        });
    }

    public function down(): void
    {
        Schema::table('employees', function (Blueprint $t) {
            $t->dropUnique(['code']);
            $t->dropConstrainedForeignId('team_outlet_id');
            $t->dropConstrainedForeignId('secondary_outlet_id');
            $t->dropColumn([
                'code', 'pin', 'remember_token', 'is_fulltime', 'is_backup', 'is_pic',
                'birth_place', 'birth_date', 'domicile', 'phone', 'email', 'latitude', 'longitude', 'locked_until',
            ]);
        });

        Schema::table('outlets', function (Blueprint $t) {
            $t->dropColumn(['address', 'phone', 'opening_hours', 'latitude', 'longitude', 'geofence_radius_m', 'sort_order']);
        });
    }
};
