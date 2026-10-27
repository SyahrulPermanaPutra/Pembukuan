<?php

namespace Tests\Feature\Karyawan;

use App\Enums\AttendanceReviewStatus;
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
use Illuminate\Testing\TestResponse;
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

    private function absen(string $type, string $shift = 'pagi', string $date = '2026-11-10', array $location = ['latitude' => -7.2906, 'longitude' => 112.7961, 'accuracy' => 12]): TestResponse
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

    public function test_check_in_at_an_outlet_without_coordinates_is_flagged(): void
    {
        $this->outlet->update(['latitude' => null, 'longitude' => null]);
        $this->travelTo('2026-11-10 08:30');

        $this->absen('check_in')->assertSessionHasNoErrors();

        $a = Attendance::sole();
        $this->assertTrue($a->is_flagged);
        $this->assertStringContainsString('Outlet belum punya koordinat', $a->flag_reason);
    }

    public function test_cannot_check_in_elsewhere_while_still_checked_in(): void
    {
        $upn = Outlet::factory()->withShifts()->at(-7.3337, 112.7880, 100)->create(['name' => 'Outlet Upn']);
        $upnPagi = $upn->shifts()->where('name', 'pagi')->first();
        $this->travelTo('2026-11-10 08:30');
        $this->absen('check_in');

        $this->get('/karyawan/absensi?outlet='.$upn->id)
            ->assertSee('Kamu masih tercatat masuk di Shift Pagi')
            ->assertDontSee('Absen masuk Shift Pagi');
        $this->post('/karyawan/absensi', ['type' => 'check_in', 'shift_key' => $upnPagi->id.'|2026-11-10', 'latitude' => -7.3337, 'longitude' => 112.7880, 'accuracy' => 10])
            ->assertSessionHasErrors('attendance');
        $this->assertSame(1, Attendance::count());

        $this->travelTo('2026-11-10 10:00');
        $this->absen('check_out');
        $this->post('/karyawan/absensi', ['type' => 'check_in', 'shift_key' => $upnPagi->id.'|2026-11-10', 'latitude' => -7.3337, 'longitude' => 112.7880, 'accuracy' => 10])
            ->assertSessionHasNoErrors();
        $this->assertSame(3, Attendance::count());
    }

    public function test_rejected_or_expired_check_in_does_not_block_a_new_check_in(): void
    {
        $this->travelTo('2026-11-10 08:30');
        $this->absen('check_in');
        Attendance::sole()->update(['review_status' => AttendanceReviewStatus::Rejected]);

        $this->travelTo('2026-11-10 15:00');
        $this->absen('check_in', 'sore')->assertSessionHasNoErrors();

        Attendance::query()->delete();
        $this->travelTo('2026-11-10 08:30');
        $this->absen('check_in');
        $this->travelTo('2026-11-10 22:00'); // jendela pulang pagi (16:00 + 180 menit) sudah tutup
        $this->absen('check_in', 'sore')->assertSessionHasNoErrors();
    }

    public function test_check_out_shortly_after_check_in_is_flagged(): void
    {
        $this->travelTo('2026-11-10 08:30');
        $this->absen('check_in');
        $this->travelTo('2026-11-10 08:33');
        $this->absen('check_out')->assertSessionHasNoErrors();

        $out = Attendance::where('type', 'check_out')->sole();
        $this->assertTrue($out->is_flagged);
        $this->assertStringContainsString('Durasi kerja hanya 3 menit', $out->flag_reason);
    }

    private function flaggedCheckIn(): Attendance
    {
        $this->travelTo('2026-11-10 08:30');
        $this->absen('check_in', location: []);

        return Attendance::sole();
    }

    public function test_admin_approves_flagged_attendance_with_a_note(): void
    {
        $record = $this->flaggedCheckIn();
        $admin = User::factory()->admin()->create();

        Livewire::actingAs($admin)->test(ListAttendances::class)
            ->assertCanSeeTableRecords([$record])
            ->callTableAction('approve', $record, ['note' => 'GPS HP rusak, dicek CCTV']);

        $record->refresh();
        $this->assertFalse($record->is_flagged);
        $this->assertSame(AttendanceReviewStatus::Approved, $record->review_status);
        $this->assertSame('GPS HP rusak, dicek CCTV', $record->review_note);
        $this->assertSame($admin->id, $record->reviewed_by);
        $this->assertTrue(AuditLog::where('action', 'attendance_approved')->exists());
    }

    public function test_admin_rejects_with_a_reason_the_employee_can_see(): void
    {
        $record = $this->flaggedCheckIn();
        $admin = User::factory()->admin()->create();

        Livewire::actingAs($admin)->test(ListAttendances::class)
            ->callTableAction('reject', $record, ['note' => ''])
            ->assertHasTableActionErrors(['note' => 'required']);
        $this->assertTrue($record->refresh()->is_flagged);

        Livewire::actingAs($admin)->test(ListAttendances::class)
            ->callTableAction('reject', $record, ['note' => 'Tidak ada di outlet']);

        $record->refresh();
        $this->assertFalse($record->is_flagged);
        $this->assertTrue($record->isRejected());

        $this->actingAs($this->employee, 'employee')->get('/karyawan/absensi')
            ->assertSee('ditolak admin')
            ->assertSee('Tidak ada di outlet');
    }

    public function test_admin_corrects_time_keeping_the_original_and_recomputing_lateness(): void
    {
        $this->travelTo('2026-11-10 09:30');
        $this->absen('check_in');
        $record = Attendance::sole();
        $this->assertSame(60, $record->late_minutes);
        $admin = User::factory()->admin()->create();

        Livewire::actingAs($admin)->test(ListAttendances::class)
            ->callTableAction('correct', $record, ['recorded_at' => '2026-11-10 08:35', 'note' => 'Sudah datang, HP mati']);

        $record->refresh();
        $this->assertSame('2026-11-10 08:35', $record->recorded_at->format('Y-m-d H:i'));
        $this->assertSame('2026-11-10 09:30', $record->original_recorded_at->format('Y-m-d H:i'));
        $this->assertNull($record->late_minutes);
        $this->assertSame($admin->id, $record->corrected_by);
        $this->assertTrue(AuditLog::where('action', 'attendance_corrected')->exists());
    }

    public function test_correction_outside_the_shift_window_or_after_check_out_is_refused(): void
    {
        $this->travelTo('2026-11-10 08:30');
        $this->absen('check_in');
        $this->travelTo('2026-11-10 16:00');
        $this->absen('check_out');
        $checkIn = Attendance::where('type', 'check_in')->sole();
        $admin = User::factory()->admin()->create();

        Livewire::actingAs($admin)->test(ListAttendances::class)
            ->callTableAction('correct', $checkIn, ['recorded_at' => '2026-11-10 05:00', 'note' => 'x'])
            ->callTableAction('correct', $checkIn, ['recorded_at' => '2026-11-10 16:30', 'note' => 'x']);

        $this->assertSame('08:30', $checkIn->refresh()->recorded_at->format('H:i'));
        $this->assertNull($checkIn->corrected_at);
    }

    public function test_admin_fills_in_a_forgotten_check_out(): void
    {
        $this->travelTo('2026-11-10 08:30');
        $this->absen('check_in');
        $checkIn = Attendance::sole();
        $this->travelTo('2026-11-10 21:00'); // jendela pulang sudah tutup
        $admin = User::factory()->admin()->create();

        Livewire::actingAs($admin)->test(ListAttendances::class)
            ->assertTableActionVisible('addCheckOut', $checkIn)
            ->callTableAction('addCheckOut', $checkIn, ['recorded_at' => '2026-11-10 16:00', 'note' => 'Lupa absen pulang']);

        $out = Attendance::where('type', 'check_out')->sole();
        $this->assertSame('2026-11-10 16:00', $out->recorded_at->format('Y-m-d H:i'));
        $this->assertNull($out->early_minutes);
        $this->assertSame(AttendanceReviewStatus::Approved, $out->review_status);
        $this->assertSame($admin->id, $out->corrected_by);

        Livewire::actingAs($admin)->test(ListAttendances::class)
            ->assertTableActionHidden('addCheckOut', $checkIn);
    }
}
