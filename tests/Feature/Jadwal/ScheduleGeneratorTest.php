<?php

namespace Tests\Feature\Jadwal;

use App\Enums\ScheduleNoteType;
use App\Models\Employee;
use App\Models\KrsEntry;
use App\Models\Outlet;
use App\Models\ScheduleNote;
use App\Models\ScheduleSlot;
use App\Models\Setting;
use App\Models\ShiftRequest;
use App\Services\Jadwal\ScheduleGenerator;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Random\Engine\Mt19937;
use Random\Randomizer;
use Tests\TestCase;

class ScheduleGeneratorTest extends TestCase
{
    use RefreshDatabase;

    private function generate(int $year = 2026, int $month = 11): array
    {
        return (new ScheduleGenerator(new Randomizer(new Mt19937(42))))->generateMonth($year, $month);
    }

    private function slotsOn(string $date, ?Outlet $outlet = null, ?string $shift = null)
    {
        return ScheduleSlot::query()->where('date', $date)
            ->when($outlet, fn ($q) => $q->where('outlet_id', $outlet->id))
            ->when($shift, fn ($q) => $q->forShiftName($shift))
            ->get();
    }

    public function test_fulltime_fills_both_shifts_at_home_outlet_every_day(): void
    {
        $outlet = Outlet::factory()->withShifts(capacity: 1)->create();
        $ft = Employee::factory()->fulltimeAt($outlet)->create();

        $result = $this->generate();

        $this->assertSame(60, $result['slots']); // 30 hari x 2 shift
        $this->assertSame(60, ScheduleSlot::where('employee_id', $ft->id)->count());
    }

    public function test_parttime_request_is_placed_and_respects_capacity(): void
    {
        $outlet = Outlet::factory()->withShifts(capacity: 1)->create();
        [$a, $b] = Employee::factory()->count(2)->inTeam($outlet)->create();
        ShiftRequest::create(['employee_id' => $a->id, 'date' => '2026-11-03', 'shift' => 'pagi']);
        ShiftRequest::create(['employee_id' => $b->id, 'date' => '2026-11-03', 'shift' => 'pagi']);

        $this->generate();

        $pagi = $this->slotsOn('2026-11-03', $outlet, 'pagi');
        $this->assertCount(1, $pagi);
        $this->assertContains($pagi->first()->employee_id, [$a->id, $b->id]);
        $this->assertTrue(ScheduleNote::where('date', '2026-11-03')->where('type', ScheduleNoteType::RequestUnfulfilled)->exists());
    }

    public function test_requester_prefers_own_team_outlet(): void
    {
        $home = Outlet::factory()->withShifts(capacity: 1)->create(['sort_order' => 2]);
        $other = Outlet::factory()->withShifts(capacity: 1)->create(['sort_order' => 1]);
        $emp = Employee::factory()->inTeam($home)->create();
        ShiftRequest::create(['employee_id' => $emp->id, 'date' => '2026-11-05', 'shift' => 'sore']);

        $this->generate();

        $this->assertSame($home->id, ScheduleSlot::where('employee_id', $emp->id)->where('date', '2026-11-05')->value('outlet_id'));
        $this->assertNull($this->slotsOn('2026-11-05', $other, 'sore')->first()->employee_id);
    }

    public function test_unfilled_slots_are_recorded_as_shortage(): void
    {
        $outlet = Outlet::factory()->withShifts(capacity: 1)->create();

        $this->generate();

        $this->assertSame(60, ScheduleSlot::whereNull('employee_id')->count());
        $this->assertSame(60, ScheduleNote::where('type', ScheduleNoteType::Shortage)->count());
    }

    public function test_unmapped_parttime_is_not_scheduled_and_noted_once(): void
    {
        Outlet::factory()->withShifts(capacity: 1)->create();
        $emp = Employee::factory()->create(); // tanpa tim, bukan backup

        $this->generate();

        $this->assertSame(0, ScheduleSlot::where('employee_id', $emp->id)->count());
        $this->assertSame(1, ScheduleNote::where('type', ScheduleNoteType::Unmapped)->where('employee_id', $emp->id)->count());
    }

    public function test_leave_quota_rejects_latest_requester_who_can_then_fill_shortage(): void
    {
        $outlet = Outlet::factory()->withShifts(capacity: 1)->create();
        [$first, $second] = Employee::factory()->count(2)->inTeam($outlet)->create();
        Setting::put(Setting::LEAVE_QUOTA_PER_DAY, '1');

        $this->travelTo('2026-10-01 08:00');
        ShiftRequest::create(['employee_id' => $first->id, 'date' => '2026-11-10', 'shift' => 'libur']);
        $this->travelTo('2026-10-01 09:00');
        ShiftRequest::create(['employee_id' => $second->id, 'date' => '2026-11-10', 'shift' => 'libur']);
        $this->travelBack();

        $this->generate();

        $working = $this->slotsOn('2026-11-10')->pluck('employee_id');
        $this->assertNotContains($first->id, $working);
        $this->assertContains($second->id, $working);
        $this->assertTrue(ScheduleNote::where('type', ScheduleNoteType::LeaveRejected)->where('employee_id', $second->id)->exists());
    }

    public function test_krs_conflict_is_avoided_when_alternative_exists(): void
    {
        $outlet = Outlet::factory()->withShifts(capacity: 1)->create();
        [$student, $free] = Employee::factory()->count(2)->inTeam($outlet)->create();
        // 2026-11-02 = Senin; kuliah 09:00-11:00 bentrok shift pagi (08:30-16:00)
        KrsEntry::create(['employee_id' => $student->id, 'day_of_week' => 1, 'start_time' => '09:00', 'end_time' => '11:00']);
        ShiftRequest::create(['employee_id' => $student->id, 'date' => '2026-11-02', 'shift' => 'pagi']);
        ShiftRequest::create(['employee_id' => $free->id, 'date' => '2026-11-02', 'shift' => 'pagi']);

        $this->generate();

        $this->assertSame($free->id, $this->slotsOn('2026-11-02', $outlet, 'pagi')->first()->employee_id);
    }

    public function test_auto_flex_middle_is_filled_from_free_employees(): void
    {
        $outlet = Outlet::factory()->withShifts(capacity: 1, middle: true)->create();
        Employee::factory()->count(3)->inTeam($outlet)->create();

        $this->generate();

        $middle = $this->slotsOn('2026-11-15', $outlet, 'middle');
        $this->assertCount(1, $middle);
        $this->assertNotNull($middle->first()->employee_id);
        // Satu orang hanya satu slot per hari
        $ids = $this->slotsOn('2026-11-15')->pluck('employee_id')->filter();
        $this->assertSame($ids->count(), $ids->unique()->count());
    }

    public function test_one_employee_never_gets_the_same_shift_twice_a_day(): void
    {
        $a = Outlet::factory()->withShifts(capacity: 2)->create();
        $b = Outlet::factory()->withShifts(capacity: 2)->create();
        Employee::factory()->count(3)->inTeam($a)->create();
        Employee::factory()->count(3)->inTeam($b)->create();

        $this->generate();

        $dupes = ScheduleSlot::query()->whereNotNull('employee_id')
            ->selectRaw('employee_id, date, COUNT(*) n')->groupBy('employee_id', 'date')->havingRaw('COUNT(*) > 1')->count();
        $this->assertSame(0, $dupes, 'parttime maksimal satu shift per hari');
    }

    public function test_regenerate_replaces_previous_month_only(): void
    {
        $outlet = Outlet::factory()->withShifts(capacity: 1)->create();
        ScheduleSlot::create(['outlet_id' => $outlet->id, 'outlet_shift_id' => $outlet->shifts()->value('id'), 'date' => '2026-12-01', 'status' => 'empty']);

        $this->generate();
        $this->generate();

        $this->assertSame(60, ScheduleSlot::whereBetween('date', ['2026-11-01', '2026-11-30'])->count());
        $this->assertTrue(ScheduleSlot::where('date', '2026-12-01')->exists());
    }
}
