<?php

namespace Tests\Feature\Jadwal;

use App\Models\Employee;
use App\Models\Outlet;
use App\Models\ScheduleSlot;
use App\Models\Setting;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class ImportLegacyJadwalTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config(['database.connections.jadwal_legacy' => ['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => '']]);
        $schema = Schema::connection('jadwal_legacy');

        $schema->create('outlets', function (Blueprint $t) {
            $t->id();
            $t->string('name');
            $t->boolean('has_fulltime')->default(false);
            $t->integer('fulltime_employee_id')->nullable();
            $t->string('alamat')->nullable();
            $t->decimal('latitude', 10, 7)->nullable();
            $t->decimal('longitude', 10, 7)->nullable();
        });
        $schema->create('shifts_config', function (Blueprint $t) {
            $t->id();
            $t->integer('outlet_id');
            $t->string('shift_name');
            $t->string('label');
            $t->string('jam_masuk');
            $t->string('jam_pulang');
            $t->integer('capacity');
            $t->string('fill_mode');
            $t->integer('sort_order');
        });
        $schema->create('employees', function (Blueprint $t) {
            $t->id();
            $t->string('code');
            $t->string('name');
            $t->integer('outlet_id')->nullable();
            $t->boolean('is_fulltime');
            $t->string('pin');
            $t->boolean('active');
            $t->integer('team_outlet_id')->nullable();
            $t->boolean('is_pic')->default(false);
        });
        $schema->create('requests', function (Blueprint $t) {
            $t->id();
            $t->integer('employee_id');
            $t->string('tanggal');
            $t->string('shift_name');
            $t->dateTime('requested_at')->nullable();
        });
        $schema->create('schedule', function (Blueprint $t) {
            $t->id();
            $t->integer('outlet_id');
            $t->string('tanggal');
            $t->string('shift_name');
            $t->integer('employee_id')->nullable();
            $t->string('status');
            $t->string('note')->nullable();
            $t->string('updated_by')->nullable();
        });
        $schema->create('settings', function (Blueprint $t) {
            $t->string('setting_key')->primary();
            $t->string('value')->nullable();
        });

        $db = DB::connection('jadwal_legacy');
        $db->table('outlets')->insert([
            ['id' => 1, 'name' => 'Outlet Keputih', 'fulltime_employee_id' => 1, 'alamat' => 'Jl. Keputih', 'latitude' => -7.29, 'longitude' => 112.79],
            ['id' => 2, 'name' => 'Outlet Baru', 'fulltime_employee_id' => null, 'alamat' => null, 'latitude' => null, 'longitude' => null],
        ]);
        $db->table('shifts_config')->insert([
            ['outlet_id' => 1, 'shift_name' => 'pagi', 'label' => 'Shift Pagi', 'jam_masuk' => '08:30', 'jam_pulang' => '16:00', 'capacity' => 2, 'fill_mode' => 'request', 'sort_order' => 0],
            ['outlet_id' => 2, 'shift_name' => 'middle', 'label' => 'Shift Middle', 'jam_masuk' => '11:30', 'jam_pulang' => '19:00', 'capacity' => 1, 'fill_mode' => 'auto_flex', 'sort_order' => 0],
        ]);
        $db->table('employees')->insert([
            ['id' => 1, 'code' => 'SHR', 'name' => 'SHR (Fulltime)', 'outlet_id' => null, 'is_fulltime' => 1, 'pin' => 'scrypt:32768:8:1$abc$def', 'active' => 1, 'team_outlet_id' => 1, 'is_pic' => 1],
            ['id' => 2, 'code' => 'ADL', 'name' => 'Adel', 'outlet_id' => null, 'is_fulltime' => 0, 'pin' => '1234', 'active' => 1, 'team_outlet_id' => 2, 'is_pic' => 0],
        ]);
        $db->table('requests')->insert(['employee_id' => 2, 'tanggal' => '2026-09-03', 'shift_name' => 'libur', 'requested_at' => '2026-08-20 10:00:00']);
        $db->table('schedule')->insert([
            ['outlet_id' => 1, 'tanggal' => '2026-09-03', 'shift_name' => 'pagi', 'employee_id' => 1, 'status' => 'terisi', 'note' => null, 'updated_by' => null],
            ['outlet_id' => 1, 'tanggal' => '2026-09-03', 'shift_name' => 'pagi', 'employee_id' => null, 'status' => 'kosong', 'note' => null, 'updated_by' => 'admin'],
        ]);
        $db->table('settings')->insert(['setting_key' => 'libur_capacity_per_day', 'value' => '3']);
    }

    public function test_imports_legacy_data_and_matches_existing_master_data(): void
    {
        $keputih = Outlet::factory()->create(['code' => 'keputih', 'name' => 'Degan Ndhul - Keputih']);
        $existing = Employee::factory()->create(['code' => 'SHR', 'pin' => null]);

        $this->artisan('jadwal:import-legacy')->assertSuccessful();
        $this->artisan('jadwal:import-legacy')->assertSuccessful(); // idempoten

        $this->assertSame(2, Outlet::count());
        $this->assertSame('Jl. Keputih', $keputih->fresh()->address);
        $this->assertTrue(Outlet::where('code', 'baru')->exists());

        $shr = $existing->fresh();
        $this->assertTrue($shr->is_fulltime);
        $this->assertSame($keputih->id, $shr->outlet_id);
        $this->assertTrue($shr->is_pic);
        $this->assertNull($shr->pin, 'hash scrypt Werkzeug tidak dipindahkan');

        $adl = Employee::where('code', 'ADL')->sole();
        $this->assertTrue(Hash::check('1234', $adl->pin), 'PIN plaintext lama tetap bisa dipakai');
        $this->assertSame('libur', $adl->shiftRequests()->value('shift'));

        $this->assertSame(2, ScheduleSlot::count());
        $this->assertSame(1, ScheduleSlot::whereNull('employee_id')->where('adjusted_by', 'admin')->count());
        $this->assertSame(3, Setting::leaveQuotaPerDay());
        $this->assertSame(1, $keputih->shifts()->count());
    }
}
