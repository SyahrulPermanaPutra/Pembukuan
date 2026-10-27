<?php

namespace Tests\Feature\Karyawan;

use App\Enums\PinRequestStatus;
use App\Enums\ScheduleSlotStatus;
use App\Enums\VisibilityMode;
use App\Models\Employee;
use App\Models\KrsEntry;
use App\Models\Outlet;
use App\Models\RequestPeriod;
use App\Models\ScheduleSlot;
use App\Models\ScheduleVisibility;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class EmployeePortalTest extends TestCase
{
    use RefreshDatabase;

    public function test_employee_can_login_with_code_and_pin(): void
    {
        $emp = Employee::factory()->create(['code' => 'SGH']);

        $this->post('/karyawan/login', ['code' => 'sgh', 'pin' => '482913'])
            ->assertRedirect(route('karyawan.home'));

        $this->assertAuthenticatedAs($emp, 'employee');
        $this->assertGuest('web');
    }

    public function test_wrong_pin_is_rejected_and_account_locks_after_repeated_failures(): void
    {
        $emp = Employee::factory()->create(['code' => 'NUR']);

        $this->post('/karyawan/login', ['code' => 'NUR', 'pin' => '000001'])->assertSessionHasErrors('code');
        $this->assertGuest('employee');

        // 10 gagal dari berbagai IP mengunci akun
        foreach (range(1, 10) as $i) {
            $this->withServerVariables(['REMOTE_ADDR' => "10.0.0.{$i}"])->post('/karyawan/login', ['code' => 'NUR', 'pin' => '000001']);
        }
        $this->assertTrue($emp->fresh()->isLocked());

        $this->withServerVariables(['REMOTE_ADDR' => '10.0.1.1'])->post('/karyawan/login', ['code' => 'NUR', 'pin' => '482913']);
        $this->assertGuest('employee');
    }

    public function test_employee_without_pin_cannot_login(): void
    {
        Employee::factory()->create(['code' => 'ALF', 'pin' => null]);

        $this->post('/karyawan/login', ['code' => 'ALF', 'pin' => ''])->assertSessionHasErrors();
        $this->assertGuest('employee');
    }

    public function test_guest_is_redirected_to_employee_login(): void
    {
        $this->get('/karyawan')->assertRedirect(route('karyawan.login'));
    }

    public function test_deactivated_employee_session_is_revoked(): void
    {
        $emp = Employee::factory()->inactive()->create();

        $this->actingAs($emp, 'employee')->get('/karyawan')->assertRedirect(route('karyawan.login'));
        $this->assertGuest('employee');
    }

    public function test_portal_pages_render(): void
    {
        $outlet = Outlet::factory()->withShifts()->create();
        $emp = Employee::factory()->inTeam($outlet)->create();
        ScheduleSlot::create(['outlet_id' => $outlet->id, 'outlet_shift_id' => $outlet->shifts()->value('id'), 'date' => now()->startOfMonth()->toDateString(), 'employee_id' => $emp->id, 'status' => ScheduleSlotStatus::Filled]);

        $this->actingAs($emp, 'employee');
        $this->get('/karyawan')->assertOk()->assertSee('Ajukan perubahan jadwal');
        $this->get('/karyawan/jadwal')->assertOk()->assertSee($emp->code);
        $this->get('/karyawan/profil')->assertOk();
        $this->get('/karyawan/krs')->assertOk();
        $this->get('/karyawan/outlet')->assertOk()->assertSee($outlet->name);
        $this->get('/karyawan/slip')->assertOk();
    }

    public function test_saving_month_requests(): void
    {
        $this->travelTo('2026-10-20 10:00');
        RequestPeriod::create(['year' => 2026, 'month' => 11, 'opens_at' => '2026-10-15', 'closes_at' => '2026-10-25']);
        Outlet::factory()->withShifts()->create(); // pilihan request mengikuti konfigurasi shift outlet
        $emp = Employee::factory()->create();

        $this->actingAs($emp, 'employee')
            ->put('/karyawan/request', ['year' => 2026, 'month' => 11, 'shifts' => ['2026-11-01' => 'pagi', '2026-11-02' => 'libur', '2026-12-01' => 'sore']])
            ->assertRedirect();

        $this->assertSame(2, $emp->shiftRequests()->count());
    }

    public function test_invalid_shift_choice_is_rejected(): void
    {
        $emp = Employee::factory()->create();

        $this->actingAs($emp, 'employee')
            ->put('/karyawan/request', ['year' => 2026, 'month' => 11, 'shifts' => ['2026-11-01' => 'lembur']])
            ->assertSessionHasErrors('shifts.2026-11-01');
    }

    public function test_hidden_month_is_not_shown(): void
    {
        $emp = Employee::factory()->create();
        ScheduleVisibility::create(['year' => 2026, 'month' => 11, 'mode' => VisibilityMode::Hidden]);

        $this->actingAs($emp, 'employee')->get('/karyawan/jadwal?year=2026&month=11')
            ->assertOk()->assertSee('belum dipublikasikan');
    }

    public function test_pin_change_request_requires_strong_pin_and_is_pending(): void
    {
        $emp = Employee::factory()->create();
        $this->actingAs($emp, 'employee');

        $this->post('/karyawan/profil/pin', ['new_pin' => '123456', 'new_pin_confirmation' => '123456'])->assertSessionHasErrors('new_pin');
        $this->post('/karyawan/profil/pin', ['new_pin' => '739152', 'new_pin_confirmation' => '739152'])->assertSessionHasNoErrors();

        $this->assertSame(PinRequestStatus::Pending, $emp->pinChangeRequests()->first()->status);
        $this->assertTrue($emp->fresh()->pin !== null && ! password_verify('739152', $emp->fresh()->pin), 'PIN lama tetap berlaku sebelum approval');
    }

    public function test_employee_cannot_delete_someone_elses_krs(): void
    {
        [$me, $other] = Employee::factory()->count(2)->create();
        $krs = KrsEntry::create(['employee_id' => $other->id, 'day_of_week' => 1, 'start_time' => '08:00', 'end_time' => '10:00']);

        $this->actingAs($me, 'employee')->delete("/karyawan/krs/{$krs->id}")->assertNotFound();
        $this->assertModelExists($krs);
    }

    public function test_only_pic_can_open_team_schedule_and_export(): void
    {
        $this->actingAs(Employee::factory()->create(), 'employee')->get('/karyawan/tim')->assertRedirect(route('karyawan.home'));

        $pic = Employee::factory()->pic()->create();
        $this->actingAs($pic, 'employee')->get('/karyawan/tim')->assertOk();
        $this->actingAs($pic, 'employee')->get('/karyawan/tim/export?year=2026&month=11')
            ->assertOk()->assertHeader('content-type', 'text/csv; charset=UTF-8');
    }

    public function test_locked_month_shows_error_and_change_request_can_be_submitted(): void
    {
        $this->travelTo('2026-11-05 10:00');
        $emp = Employee::factory()->create();
        $this->actingAs($emp, 'employee');

        $this->put('/karyawan/request', ['year' => 2026, 'month' => 11, 'shifts' => ['2026-11-10' => 'libur']])->assertSessionHasErrors('shifts');
        $this->post('/karyawan/pengajuan', ['date' => '2026-11-10', 'requested_shift' => 'libur', 'reason' => 'Acara keluarga'])->assertSessionHasNoErrors();

        $this->assertSame(1, $emp->shiftChangeRequests()->count());
        $this->get('/karyawan?year=2026&month=11')->assertOk()->assertSee('Menunggu');
    }

    public function test_employee_sees_only_own_payslip(): void
    {
        [$me, $other] = Employee::factory()->count(2)->create();
        $this->actingAs($me, 'employee');

        $this->get('/karyawan/slip?year=2026&month=11')->assertOk()->assertSee('Gaji November 2026');
        $this->get(route('payslips.print', ['employee' => $me, 'from' => '2026-11-01', 'to' => '2026-11-30']))->assertOk()->assertSee($me->name);
        $this->get(route('payslips.print', $other))->assertForbidden();
    }
}
