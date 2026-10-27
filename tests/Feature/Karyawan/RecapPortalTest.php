<?php

namespace Tests\Feature\Karyawan;

use App\Enums\ScheduleSlotStatus;
use App\Models\BookkeepingEntry;
use App\Models\Employee;
use App\Models\Outlet;
use App\Models\OutletShift;
use App\Models\ScheduleSlot;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class RecapPortalTest extends TestCase
{
    use RefreshDatabase;

    private Outlet $outlet;

    private Employee $employee;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-11-10 15:30'); // 30 menit sebelum shift pagi (08:30–16:00) selesai
        $this->outlet = Outlet::factory()->withShifts()->at(-7.2905, 112.7960, 100)->create();
        $this->employee = Employee::factory()->create();
        $this->schedule($this->employee, 'pagi');
        $this->actingAs($this->employee, 'employee');
    }

    private function shift(string $name): OutletShift
    {
        return $this->outlet->shifts()->where('name', $name)->first();
    }

    private function schedule(Employee $employee, string $shift): void
    {
        ScheduleSlot::create(['outlet_id' => $this->outlet->id, 'outlet_shift_id' => $this->shift($shift)->id, 'date' => '2026-11-10', 'employee_id' => $employee->id, 'status' => ScheduleSlotStatus::Filled]);
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function payload(array $overrides = []): array
    {
        return $overrides + [
            'outlet_id' => $this->outlet->id,
            'shift_key' => $this->shift('pagi')->id.'|2026-11-10',
            'start_time' => '08:30',
            'end_time' => '16:00',
            'transaksi' => '1.500.000',
            'cash' => '1.000.000',
            'qris' => '500.000',
            'latitude' => -7.2906,
            'longitude' => 112.7961,
            'accuracy' => 15,
        ];
    }

    public function test_recap_page_defaults_to_todays_outlet_and_open_shift(): void
    {
        $this->get('/karyawan/rekap')->assertOk()
            ->assertSee($this->outlet->name)
            ->assertSee('Shift Pagi')
            ->assertSee('otomatis tercatat sebagai petugas', false);
    }

    public function test_employee_submits_recap_from_phone_at_the_outlet(): void
    {
        $this->post('/karyawan/rekap', $this->payload())
            ->assertRedirect(route('karyawan.recap.create', ['outlet' => $this->outlet->id]))
            ->assertSessionHasNoErrors();

        $entry = BookkeepingEntry::sole();
        $this->assertSame($this->employee->id, $entry->submitted_by_employee_id);
        $this->assertNull($entry->created_by);
        $this->assertFalse($entry->is_flagged);
        $this->assertLessThan(100, $entry->distance_m);
        $this->assertSame([$this->employee->id], $entry->participants()->pluck('employee_id')->all());
    }

    public function test_coworker_confirms_with_code_and_pin(): void
    {
        $coworker = Employee::factory()->create();
        $this->schedule($coworker, 'pagi');

        $this->post('/karyawan/rekap', $this->payload(['staff' => [['code' => $coworker->code, 'pin' => '000001']]]))
            ->assertSessionHasErrors('staff.0.code');
        $this->assertSame(0, BookkeepingEntry::count());

        $this->post('/karyawan/rekap', $this->payload(['staff' => [['code' => $coworker->code, 'pin' => '482913']]]))
            ->assertSessionHasNoErrors();
        $this->assertEqualsCanonicalizing([$this->employee->id, $coworker->id], BookkeepingEntry::sole()->participants()->pluck('employee_id')->all());
    }

    public function test_recap_sent_away_from_the_outlet_or_without_location_is_flagged(): void
    {
        $this->post('/karyawan/rekap', $this->payload(['latitude' => -7.2575, 'longitude' => 112.7521])); // ± 6 km
        $far = BookkeepingEntry::sole();
        $this->assertTrue($far->is_flagged);
        $this->assertStringContainsString('di luar outlet', $far->flag_reason);

        $far->delete();
        $this->post('/karyawan/rekap', $this->payload(['latitude' => null, 'longitude' => null, 'accuracy' => null]));
        $this->assertStringContainsString('Lokasi HP tidak tersedia', BookkeepingEntry::sole()->flag_reason);
    }

    public function test_shift_outside_the_recap_window_is_rejected(): void
    {
        $this->post('/karyawan/rekap', $this->payload(['shift_key' => $this->shift('sore')->id.'|2026-11-10']))
            ->assertSessionHasErrors('outlet_shift_id');
        $this->assertSame(0, BookkeepingEntry::count());
    }

    public function test_tablet_flow_is_off_by_default(): void
    {
        auth('employee')->logout();
        $tablet = User::factory()->outletDevice($this->outlet)->create(['password' => 'tablet-pass-123']);

        $this->post('/login', ['username' => $tablet->username, 'password' => 'tablet-pass-123'])->assertSessionHasErrors('username');
        $this->assertGuest('web');
        $this->actingAs($tablet, 'web')->get('/input')->assertNotFound();
    }
}
