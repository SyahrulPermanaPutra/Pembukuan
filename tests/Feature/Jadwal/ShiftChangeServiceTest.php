<?php

namespace Tests\Feature\Jadwal;

use App\Enums\ScheduleSlotStatus;
use App\Enums\ShiftChangeStatus;
use App\Models\Employee;
use App\Models\KrsEntry;
use App\Models\Outlet;
use App\Models\ScheduleSlot;
use App\Models\ShiftRequest;
use App\Models\User;
use App\Services\Jadwal\ShiftChangeService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

class ShiftChangeServiceTest extends TestCase
{
    use RefreshDatabase;

    private Outlet $outlet;

    private User $admin;

    private ShiftChangeService $service;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-11-05 09:00');
        $this->outlet = Outlet::factory()->withShifts(capacity: 1)->create();
        $this->admin = User::factory()->admin()->create();
        $this->service = app(ShiftChangeService::class);
    }

    private function slot(string $shift, ?Employee $employee): ScheduleSlot
    {
        return ScheduleSlot::create([
            'outlet_id' => $this->outlet->id,
            'outlet_shift_id' => $this->outlet->shifts()->where('name', $shift)->value('id'),
            'date' => '2026-11-10',
            'employee_id' => $employee?->id,
            'status' => $employee ? ScheduleSlotStatus::Filled : ScheduleSlotStatus::Empty,
        ]);
    }

    public function test_submitting_does_not_change_the_schedule(): void
    {
        $emp = Employee::factory()->inTeam($this->outlet)->create();
        Employee::factory()->inTeam($this->outlet)->create();
        $pagi = $this->slot('pagi', $emp);

        $request = $this->service->submit($emp, '2026-11-10', 'libur', 'Keluarga sakit');

        $this->assertSame(ShiftChangeStatus::Pending, $request->status);
        $this->assertSame($emp->id, $pagi->fresh()->employee_id);
    }

    public function test_past_dates_cannot_be_requested(): void
    {
        $emp = Employee::factory()->create();

        $this->expectException(ValidationException::class);
        $this->service->submit($emp, '2026-11-04', 'libur', 'Kemarin sakit');
    }

    public function test_approved_leave_uses_substitute_that_follows_generator_rules(): void
    {
        $emp = Employee::factory()->inTeam($this->outlet)->create();
        $student = Employee::factory()->inTeam($this->outlet)->create(['code' => 'AAA1']); // 2026-11-10 = Selasa
        KrsEntry::create(['employee_id' => $student->id, 'day_of_week' => 2, 'start_time' => '09:00', 'end_time' => '11:00']);
        $onLeave = Employee::factory()->inTeam($this->outlet)->create(['code' => 'AAA2']);
        ShiftRequest::create(['employee_id' => $onLeave->id, 'date' => '2026-11-10', 'shift' => 'libur']);
        Employee::factory()->create(['code' => 'AAA3']); // belum dipetakan
        $good = Employee::factory()->inTeam($this->outlet)->create(['code' => 'ZZZ9']);
        $pagi = $this->slot('pagi', $emp);

        $request = $this->service->submit($emp, '2026-11-10', 'libur', 'Keluarga sakit');
        $this->assertSame($good->id, $this->service->suggestedSubstitute($request)?->id);

        $this->service->approve($request, $this->admin);

        $this->assertSame($good->id, $pagi->fresh()->employee_id);
        $this->assertSame($good->id, $request->fresh()->substitute_employee_id);
        $this->assertSame('libur', $emp->shiftRequests()->where('date', '2026-11-10')->value('shift'));
    }

    public function test_approver_can_pick_substitute_but_not_one_already_working(): void
    {
        [$emp, $busy, $free] = Employee::factory()->count(3)->inTeam($this->outlet)->create();
        $this->slot('pagi', $emp);
        $this->slot('sore', $busy);
        $request = $this->service->submit($emp, '2026-11-10', 'libur', 'Acara keluarga');

        try {
            $this->service->approve($request, $this->admin, $busy->id);
            $this->fail('Pengganti yang sudah bertugas harus ditolak');
        } catch (ValidationException) {
            $this->assertTrue($request->fresh()->isPending());
        }

        $this->service->approve($request, $this->admin, $free->id);
        $this->assertSame($free->id, ScheduleSlot::forShiftName('pagi')->value('employee_id'));
    }

    public function test_shift_change_moves_employee_to_empty_slot(): void
    {
        [$emp, $sub] = Employee::factory()->count(2)->inTeam($this->outlet)->create();
        $pagi = $this->slot('pagi', $emp);
        $sore = $this->slot('sore', null);

        $request = $this->service->submit($emp, '2026-11-10', 'sore', 'Kuliah pagi');
        $this->service->approve($request, $this->admin);

        $this->assertSame($emp->id, $sore->fresh()->employee_id);
        $this->assertSame($sub->id, $pagi->fresh()->employee_id);
    }

    public function test_shift_change_without_empty_slot_cannot_be_approved(): void
    {
        [$emp, $other] = Employee::factory()->count(2)->inTeam($this->outlet)->create();
        $this->slot('pagi', $emp);
        $this->slot('sore', $other);
        $request = $this->service->submit($emp, '2026-11-10', 'sore', 'Kuliah pagi');

        $this->expectException(ValidationException::class);
        $this->service->approve($request, $this->admin);
    }

    public function test_two_approvals_never_share_the_same_substitute(): void
    {
        $second = Outlet::factory()->withShifts(capacity: 1)->create();
        [$a, $b] = Employee::factory()->count(2)->inTeam($this->outlet)->create();
        $onlyFree = Employee::factory()->inTeam($this->outlet)->create();
        $this->slot('pagi', $a);
        $slotB = ScheduleSlot::create(['outlet_id' => $second->id, 'outlet_shift_id' => $second->shifts()->where('name', 'pagi')->value('id'), 'date' => '2026-11-10', 'employee_id' => $b->id, 'status' => ScheduleSlotStatus::Filled]);

        $this->service->approve($this->service->submit($a, '2026-11-10', 'libur', 'Sakit demam'), $this->admin);
        $this->service->approve($this->service->submit($b, '2026-11-10', 'libur', 'Sakit demam'), $this->admin);

        $this->assertSame(1, ScheduleSlot::where('employee_id', $onlyFree->id)->count());
        $this->assertNull($slotB->fresh()->employee_id);
    }

    public function test_only_pic_of_the_same_team_may_decide(): void
    {
        $otherTeam = Outlet::factory()->withShifts()->create();
        $emp = Employee::factory()->inTeam($this->outlet)->create();
        $pic = Employee::factory()->inTeam($this->outlet)->pic()->create();
        $foreignPic = Employee::factory()->inTeam($otherTeam)->pic()->create();
        $request = $this->service->submit($emp, '2026-11-10', 'libur', 'Ujian susulan');

        $this->assertTrue($this->service->canDecide($pic, $request));
        $this->assertFalse($this->service->canDecide($foreignPic, $request));
        $this->assertFalse($this->service->canDecide($emp, $request));

        $this->expectException(HttpException::class);
        $this->service->approve($request, $foreignPic);
    }

    public function test_request_for_a_date_that_has_passed_cannot_be_approved(): void
    {
        $emp = Employee::factory()->inTeam($this->outlet)->create();
        $pagi = $this->slot('pagi', $emp);
        $request = $this->service->submit($emp, '2026-11-10', 'libur', 'Keluarga sakit');

        $this->travelTo('2026-11-11 08:00');

        $this->expectException(ValidationException::class);
        try {
            $this->service->approve($request, $this->admin);
        } finally {
            $this->assertSame(ShiftChangeStatus::Pending, $request->fresh()->status);
            $this->assertSame($emp->id, $pagi->fresh()->employee_id);
        }
    }
}
