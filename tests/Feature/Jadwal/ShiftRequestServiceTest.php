<?php

namespace Tests\Feature\Jadwal;

use App\Enums\ScheduleSlotStatus;
use App\Models\Employee;
use App\Models\Outlet;
use App\Models\RequestPeriod;
use App\Models\ScheduleSlot;
use App\Models\ShiftRequest;
use App\Services\Jadwal\ShiftRequestService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class ShiftRequestServiceTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-10-20 10:00');
    }

    private function openNovember(): void
    {
        RequestPeriod::create(['year' => 2026, 'month' => 11, 'opens_at' => '2026-10-15 00:00', 'closes_at' => '2026-10-25 23:59']);
    }

    public function test_requests_are_rejected_when_no_window_is_open(): void
    {
        $emp = Employee::factory()->create();

        $this->expectException(ValidationException::class);
        app(ShiftRequestService::class)->saveMonth($emp, 2026, 11, ['2026-11-01' => 'pagi']);
    }

    public function test_requests_are_saved_while_window_is_open(): void
    {
        $this->openNovember();
        $emp = Employee::factory()->create();

        $changed = app(ShiftRequestService::class)->saveMonth($emp, 2026, 11, ['2026-11-01' => 'pagi', '2026-11-02' => 'libur']);

        $this->assertSame(2, $changed);
        $this->assertSame(['pagi', 'libur'], $emp->shiftRequests()->orderBy('date')->pluck('shift')->all());
    }

    public function test_window_closes_at_configured_time(): void
    {
        $this->openNovember();
        $emp = Employee::factory()->create();
        $this->travelTo('2026-10-26 00:00');

        $this->expectException(ValidationException::class);
        app(ShiftRequestService::class)->saveMonth($emp, 2026, 11, ['2026-11-01' => 'pagi']);
    }

    public function test_generated_dates_are_locked_and_nothing_is_saved_partially(): void
    {
        $this->openNovember();
        $outlet = Outlet::factory()->withShifts(capacity: 1)->create();
        $emp = Employee::factory()->create();
        ScheduleSlot::create(['outlet_id' => $outlet->id, 'outlet_shift_id' => $outlet->shifts()->value('id'), 'date' => '2026-11-10', 'status' => ScheduleSlotStatus::Empty]);

        try {
            app(ShiftRequestService::class)->saveMonth($emp, 2026, 11, ['2026-11-01' => 'pagi', '2026-11-10' => 'libur']);
            $this->fail('Harus ditolak');
        } catch (ValidationException $e) {
            $this->assertStringContainsString('10', $e->getMessage());
        }

        $this->assertSame(0, ShiftRequest::count(), 'tanggal 1 juga tidak ikut tersimpan');
    }

    public function test_unchanged_locked_dates_do_not_block_saving(): void
    {
        $this->openNovember();
        $outlet = Outlet::factory()->withShifts(capacity: 1)->create();
        $emp = Employee::factory()->create();
        ShiftRequest::create(['employee_id' => $emp->id, 'date' => '2026-11-10', 'shift' => 'sore']);
        ScheduleSlot::create(['outlet_id' => $outlet->id, 'outlet_shift_id' => $outlet->shifts()->value('id'), 'date' => '2026-11-10', 'status' => ScheduleSlotStatus::Empty]);

        app(ShiftRequestService::class)->saveMonth($emp, 2026, 11, ['2026-11-01' => 'pagi', '2026-11-10' => 'sore']);

        $this->assertSame(2, $emp->shiftRequests()->count());
    }
}
