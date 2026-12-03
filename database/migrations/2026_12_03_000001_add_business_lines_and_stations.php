<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Lini bisnis (Degan Ndhul, Cafe, ...): outlet & karyawan milik satu lini; jadwal, kuota libur,
 * periode request, dan visibilitas jadwal berjalan per lini. Semua data lama masuk lini Degan.
 *
 * Stasiun (mis. Bar, CS & Server, Kitchen) per lini; kebutuhan orang per stasiun per shift
 * (hari biasa / akhir pekan) di outlet_shift_stations. Lini tanpa stasiun = cara lama (kapasitas shift).
 *
 * schedule_slots: stasiun slot + lembur sebelum/sesudah shift (menit, diisi admin).
 * shift_requests.shift diperpanjang: lini berstasiun boleh memilih beberapa shift per tanggal ("OP,M1,M2").
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('business_lines', function (Blueprint $t) {
            $t->id();
            $t->string('name', 50);
            $t->string('code', 20)->unique();
            $t->string('portal_domain', 100)->nullable()->unique();
            $t->unsignedSmallInteger('sort_order')->default(0);
            $t->boolean('is_active')->default(true);
            $t->timestamps();
        });

        $deganId = DB::table('business_lines')->insertGetId([
            'name' => 'Degan Ndhul', 'code' => 'degan', 'sort_order' => 0, 'is_active' => true,
            'created_at' => now(), 'updated_at' => now(),
        ]);

        Schema::create('stations', function (Blueprint $t) {
            $t->id();
            $t->foreignId('business_line_id')->constrained()->cascadeOnDelete();
            $t->string('name', 50);
            $t->unsignedSmallInteger('sort_order')->default(0);
            $t->timestamps();
            $t->unique(['business_line_id', 'name']);
        });

        Schema::create('outlet_shift_stations', function (Blueprint $t) {
            $t->id();
            $t->foreignId('outlet_shift_id')->constrained()->cascadeOnDelete();
            $t->foreignId('station_id')->constrained()->cascadeOnDelete();
            $t->unsignedTinyInteger('weekday_capacity')->default(0);
            $t->unsignedTinyInteger('weekend_capacity')->default(0);
            $t->timestamps();
            $t->unique(['outlet_shift_id', 'station_id']);
        });

        Schema::table('outlets', function (Blueprint $t) {
            $t->foreignId('business_line_id')->nullable()->after('id')->constrained()->restrictOnDelete();
        });
        Schema::table('employees', function (Blueprint $t) {
            $t->foreignId('business_line_id')->nullable()->after('id')->constrained()->restrictOnDelete();
            $t->foreignId('station_id')->nullable()->after('secondary_outlet_id')->constrained()->nullOnDelete();
        });
        DB::table('outlets')->update(['business_line_id' => $deganId]);
        DB::table('employees')->update(['business_line_id' => $deganId]);

        Schema::table('schedule_slots', function (Blueprint $t) {
            $t->foreignId('station_id')->nullable()->after('outlet_shift_id')->constrained()->nullOnDelete();
            $t->unsignedSmallInteger('overtime_before_minutes')->default(0)->after('employee_id');
            $t->unsignedSmallInteger('overtime_after_minutes')->default(0)->after('overtime_before_minutes');
        });

        Schema::table('shift_requests', function (Blueprint $t) {
            $t->string('shift', 100)->change();
        });

        foreach (['request_periods', 'schedule_visibilities'] as $table) {
            Schema::table($table, function (Blueprint $t) {
                $t->foreignId('business_line_id')->nullable()->after('id')->constrained()->cascadeOnDelete();
            });
            DB::table($table)->update(['business_line_id' => $deganId]);
            Schema::table($table, function (Blueprint $t) {
                $t->dropUnique(['year', 'month']);
                $t->unique(['business_line_id', 'year', 'month']);
            });
        }
    }

    public function down(): void
    {
        foreach (['request_periods', 'schedule_visibilities'] as $table) {
            DB::table($table)->whereNot('business_line_id', DB::table('business_lines')->where('code', 'degan')->value('id'))->delete();
            Schema::table($table, function (Blueprint $t) {
                $t->dropUnique(['business_line_id', 'year', 'month']);
                $t->dropConstrainedForeignId('business_line_id');
                $t->unique(['year', 'month']);
            });
        }

        Schema::table('schedule_slots', function (Blueprint $t) {
            $t->dropConstrainedForeignId('station_id');
            $t->dropColumn(['overtime_before_minutes', 'overtime_after_minutes']);
        });
        Schema::table('employees', function (Blueprint $t) {
            $t->dropConstrainedForeignId('station_id');
            $t->dropConstrainedForeignId('business_line_id');
        });
        Schema::table('outlets', function (Blueprint $t) {
            $t->dropConstrainedForeignId('business_line_id');
        });

        Schema::dropIfExists('outlet_shift_stations');
        Schema::dropIfExists('stations');
        Schema::dropIfExists('business_lines');
    }
};
