<?php

namespace Tests\Feature\Karyawan;

use App\Enums\AttendanceType;
use App\Enums\ScheduleSlotStatus;
use App\Filament\Resources\Attendances\Pages\ListAttendances;
use App\Models\Attendance;
use App\Models\AuditLog;
use App\Models\Employee;
use App\Models\Outlet;
use App\Models\OutletShift;
use App\Models\ScheduleSlot;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Absen masuk & pulang dari HP: jendela waktu, terlambat/pulang awal, geofence, tanpa jadwal.
 * Outlet: pagi 08:30–16:00, sore 15:30–23:00, titik (-7.2905, 112.7960) radius 100 m.
 */
class AttendancePortalTest extends TestCase
{
    use RefreshDatabase;

    private Outlet $outlet;

    private Employee $employee;

    protected function setUp(): void
    {
        parent::setUp();
        $this->outlet = Outlet::factory()->withShifts()->at(-7.2905, 112.7960, 100)->create();
        $this->employee = Employee::factory()->create();
        $this->schedule($this->employee, 'pagi', '2026-11-10');
        $this->actingAs($this->employee, 'employee');
    }

    private function shift(string $name): OutletShift
    {
        return $this->outlet->shifts()->where('name', $name)->first();
    }

    private function schedule(Employee $employee, string $shift, string $date): ScheduleSlot
    {
        return ScheduleSlot::create(['outlet_id' => $this->outlet->id, 'outlet_shift_id' => $this->shift($shift)->id, 'date' => $date, 'employee_id' => $employee->id, 'status' => ScheduleSlotStatus::Filled]);
    }

    private function absen(string $type, string $shift = 'pagi', string $date = '2026-11-10', array $location = ['latitude' => -7.2906, 'longitude' => 112.7961, 'accuracy' => 12]): \Illuminate\Testing\TestResponse
    {
        return $this->post('/karyawan/absensi', ['type' => $type, 'shift_key' => $this->shift($shift)->id.'|'.$date] + $location);
    }

    public function test_page_lists_todays_scheduled_shift(): void
    {
        $this->travelTo('2026-11-10 08:00');

        $this->get('/karyawan/absensi')->assertOk()
            ->assertSee('Shift Pagi')
            ->assertSee('Absen masuk');
    }

    public function test_on_time_check_in_at_the_outlet_is_clean_and_linked_to_schedule(): void
    {
        $this->travelTo('2026-11-10 08:35'); // dalam toleransi 10 menit

        $this->absen('check_in')->assertRedirect(route('karyawan.attendance.index'))->assertSessionHasNoErrors();

        $a = Attendance::sole();
        $this->assertSame(AttendanceType::CheckIn, $a->type);
        $this->assertSame('2026-11-10', $a->work_date->toDateString());
        $this->assertNotNull($a->schedule_slot_id);
        $this->assertNull($a->late_minutes);
        $this->assertFalse($a->is_flagged);
        $this->assertLessThan(100, $a->distance_m);
    }

    public function test_late_check_in_records_minutes_late(): void
    {
        $this->travelTo('2026-11-10 08:55');
        $this->absen('check_in');

        $this->assertSame(25, Attendance::sole()->late_minutes);
        $this->assertSame('Telat 25 menit', Attendance::sole()->timingLabel());
    }

    public function test_check_in_is_only_open_from_an_hour_before_start_until_shift_end(): void
    {
        $this->travelTo('2026-11-10 07:00');
        $this->absen('check_in')->assertSessionHasErrors('attendance');

        $this->travelTo('2026-11-10 16:30');
        $this->absen('check_in')->assertSessionHasErrors('attendance');

        $this->assertSame(0, Attendance::count());
    }

    public function test_each_shift_has_one_check_in_and_check_out_needs_a_check_in(): void
    {
        $this->travelTo('2026-11-10 08:30');
        $this->absen('check_out')->assertSessionHasErrors('attendance');

        $this->absen('check_in')->assertSessionHasNoErrors();
        $this->absen('check_in')->assertSessionHasErrors('attendance');

        $this->assertSame(1, Attendance::count());
    }

    public function test_early_check_out_is_recorded_and_late_check_out_window_closes(): void
    {
        $this->travelTo('2026-11-10 08:30');
        $this->absen('check_in');

        $this->travelTo('2026-11-10 15:00');
        $this->absen('check_out')->assertSessionHasNoErrors();
        $this->assertSame(60, Attendance::where('type', 'check_out')->sole()->early_minutes);

        $other = Employee::factory()->create();
        $this->schedule($other, 'pagi', '2026-11-10');
        $this->actingAs($other, 'employee');
        $this->travelTo('2026-11-10 08:30');
        $this->absen('check_in');
        $this->travelTo('2026-11-10 19:30'); // lewat 16:00 + 180 menit
        $this->absen('check_out')->assertSessionHasErrors('attendance');
    }

    public function test_check_in_away_from_outlet_or_without_location_is_flagged(): void
    {
        $this->travelTo('2026-11-10 08:30');
        $this->absen('check_in', location: ['latitude' => -7.2575, 'longitude' => 112.7521, 'accuracy' => 10]); // ± 6 km
        $far = Attendance::sole();
        $this->assertTrue($far->is_flagged);
        $this->assertStringContainsString('Di luar outlet', $far->flag_reason);

        $far->delete();
        $this->absen('check_in', location: []);
        $this->assertStringContainsString('Lokasi HP tidak tersedia', Attendance::sole()->flag_reason);
    }

    public function test_unscheduled_check_in_is_allowed_but_flagged_and_can_check_out(): void
    {
        $this->travelTo('2026-11-10 15:00'); // sore belum terjadwal untuk karyawan ini
        $this->get('/karyawan/absensi?outlet='.$this->outlet->id)->assertSee('Absen masuk Shift Sore');

        $this->absen('check_in', 'sore')->assertSessionHasNoErrors();
        $a = Attendance::sole();
        $this->assertNull($a->schedule_slot_id);
        $this->assertTrue($a->is_flagged);
        $this->assertStringContainsString('Tidak terjadwal', $a->flag_reason);

        $this->travelTo('2026-11-10 23:00');
        $this->get('/karyawan/absensi')->assertSee('Absen pulang');
        $this->absen('check_out', 'sore')->assertSessionHasNoErrors();
        $this->assertSame(2, Attendance::count());
    }

    public function test_overnight_shift_check_out_after_midnight_counts_for_the_start_date(): void
    {
        $this->shift('sore')->update(['start_time' => '16:00', 'end_time' => '00:30']);
        $this->schedule($this->employee, 'sore', '2026-11-10');

        $this->travelTo('2026-11-10 16:00');
        $this->absen('check_in', 'sore');
        $this->travelTo('2026-11-11 00:40');
        $this->absen('check_out', 'sore', '2026-11-10')->assertSessionHasNoErrors();

        $out = Attendance::where('type', 'check_out')->sole();
        $this->assertSame('2026-11-10', $out->work_date->toDateString());
        $this->assertNull($out->early_minutes);
    }

    public function test_admin_reviews_flagged_attendance(): void
    {
        $this->travelTo('2026-11-10 08:30');
        $this->absen('check_in', location: []);
        $record = Attendance::sole();

        $admin = User::factory()->admin()->create();
        $this->actingAs($admin);
        Livewire::test(ListAttendances::class)
            ->assertCanSeeTableRecords([$record])
            ->callTableAction('review', $record);

        $record->refresh();
        $this->assertFalse($record->is_flagged);
        $this->assertSame($admin->id, $record->reviewed_by);
        $this->assertTrue(AuditLog::where('action', 'attendance_reviewed')->exists());
    }
}
