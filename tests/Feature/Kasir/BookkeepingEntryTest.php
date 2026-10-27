<?php

namespace Tests\Feature\Kasir;

use App\Enums\ScheduleSlotStatus;
use App\Models\AuditLog;
use App\Models\BookkeepingEntry;
use App\Models\Employee;
use App\Models\Outlet;
use App\Models\OutletShift;
use App\Models\ScheduleSlot;
use App\Models\User;
use App\Services\Kasir\RecapShiftResolver;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class BookkeepingEntryTest extends TestCase
{
    use RefreshDatabase;

    private Outlet $outlet;

    private User $tablet;

    protected function setUp(): void
    {
        parent::setUp();
        config(['kasir.tablet_enabled' => true]); // tes alur tablet outlet (cadangan)
        $this->outlet = Outlet::factory()->withShifts()->create(); // pagi 08:30-16:00, sore 15:30-23:00
        $this->tablet = User::factory()->outletDevice($this->outlet)->create();
    }

    private function shift(string $name): OutletShift
    {
        return $this->outlet->shifts()->where('name', $name)->first();
    }

    private function schedule(Employee $employee, string $shift, string $date): void
    {
        ScheduleSlot::create(['outlet_id' => $this->outlet->id, 'outlet_shift_id' => $this->shift($shift)->id, 'date' => $date, 'employee_id' => $employee->id, 'status' => ScheduleSlotStatus::Filled]);
    }

    private function payload(string $shiftKey, array $staff, array $overrides = []): array
    {
        return $overrides + [
            'shift_key' => $shiftKey,
            'start_time' => '08:30',
            'end_time' => '16:00',
            'transaksi' => '1.500.000',
            'cash' => 'Rp 1.000.000',
            'qris' => '400.000',
            'gofood' => '',
            'staff' => $staff,
        ];
    }

    public function test_only_shifts_in_their_recap_window_are_open(): void
    {
        config(['kasir.late_recap_until' => null]); // hanya jendela rekap normal
        $resolver = app(RecapShiftResolver::class);

        $this->travelTo('2026-11-10 07:00');
        $this->assertSame([], $resolver->openShifts($this->outlet));

        $this->travelTo('2026-11-10 12:00'); // pagi sedang berjalan, belum menjelang selesai
        $this->assertSame([], $resolver->openShifts($this->outlet));

        $this->travelTo('2026-11-10 15:30'); // 30 menit sebelum pagi selesai
        $this->assertSame(['pagi'], collect($resolver->openShifts($this->outlet))->pluck('shift.name')->all());

        $this->travelTo('2026-11-10 16:30'); // pagi baru selesai, sore baru mulai (belum dibuka)
        $this->assertSame(['pagi'], collect($resolver->openShifts($this->outlet))->pluck('shift.name')->all());

        $this->travelTo('2026-11-10 22:30'); // menjelang sore selesai
        $this->assertSame(['sore'], collect($resolver->openShifts($this->outlet))->pluck('shift.name')->all());
    }

    public function test_overnight_shift_recap_after_midnight_counts_for_previous_day(): void
    {
        config(['kasir.late_recap_until' => null]); // hanya jendela rekap normal
        $this->shift('sore')->update(['start_time' => '16:00', 'end_time' => '00:30']);
        $this->travelTo('2026-11-11 00:45');

        $open = app(RecapShiftResolver::class)->openShifts($this->outlet);

        $this->assertCount(1, $open);
        $this->assertSame('sore', $open[0]['shift']->name);
        $this->assertSame('2026-11-10', $open[0]['date']);
    }

    public function test_staff_confirm_with_pin_and_become_paid_shifts(): void
    {
        $this->travelTo('2026-11-10 16:10');
        [$a, $b] = Employee::factory()->count(2)->create();
        $this->schedule($a, 'pagi', '2026-11-10');
        $this->schedule($b, 'pagi', '2026-11-10');
        $key = $this->shift('pagi')->id.'|2026-11-10';

        $this->actingAs($this->tablet)->get('/input')->assertOk()->assertSee($a->code);
        $this->actingAs($this->tablet)->post('/input', $this->payload($key, [
            ['code' => strtolower($a->code), 'pin' => '482913'],
            ['code' => $b->code, 'pin' => '482913'],
        ]))->assertRedirect(route('input'))->assertSessionHasNoErrors();

        $entry = BookkeepingEntry::sole();
        $this->assertSame('2026-11-10', $entry->entry_date->toDateString());
        $this->assertSame(-100000, (int) $entry->selisih);
        $this->assertFalse($entry->is_flagged);
        $this->assertSame([$a->id, $b->id], $entry->participants()->orderBy('employee_id')->pluck('employee_id')->all());
        $this->assertTrue($entry->participants()->first()->is_scheduled);
    }

    public function test_wrong_pin_rejects_the_whole_recap(): void
    {
        $this->travelTo('2026-11-10 15:30');
        $emp = Employee::factory()->create();

        $this->actingAs($this->tablet)
            ->post('/input', $this->payload($this->shift('pagi')->id.'|2026-11-10', [['code' => $emp->code, 'pin' => '000001']]))
            ->assertSessionHasErrors('staff.0.code');

        $this->assertSame(0, BookkeepingEntry::count());
    }

    public function test_unscheduled_staff_is_allowed_but_flagged_for_review(): void
    {
        $this->travelTo('2026-11-10 15:30');
        $emp = Employee::factory()->create();

        $this->actingAs($this->tablet)->post('/input', $this->payload($this->shift('pagi')->id.'|2026-11-10', [['code' => $emp->code, 'pin' => '482913']]));

        $entry = BookkeepingEntry::sole();
        $this->assertTrue($entry->is_flagged);
        $this->assertStringContainsString($emp->code, $entry->flag_reason);
    }

    public function test_shift_that_is_not_open_cannot_be_submitted(): void
    {
        $this->travelTo('2026-11-10 09:00'); // sore belum mulai
        $emp = Employee::factory()->create();

        $this->actingAs($this->tablet)
            ->post('/input', $this->payload($this->shift('sore')->id.'|2026-11-10', [['code' => $emp->code, 'pin' => '482913']]))
            ->assertSessionHasErrors('outlet_shift_id');

        $this->assertSame(0, BookkeepingEntry::count());
    }

    public function test_same_shift_cannot_be_submitted_twice(): void
    {
        $this->travelTo('2026-11-10 15:30');
        [$a, $b] = Employee::factory()->count(2)->create();
        $key = $this->shift('pagi')->id.'|2026-11-10';

        $this->actingAs($this->tablet)->post('/input', $this->payload($key, [['code' => $a->code, 'pin' => '482913']]));
        $this->actingAs($this->tablet)->post('/input', $this->payload($key, [['code' => $b->code, 'pin' => '482913']]))
            ->assertSessionHasErrors('outlet_shift_id');

        $this->assertSame(1, BookkeepingEntry::count());
    }

    public function test_recap_change_by_employee_guard_is_attributed_in_audit_log(): void
    {
        $this->travelTo('2026-11-10 15:30');
        $emp = Employee::factory()->create();
        $this->actingAs($this->tablet)->post('/input', $this->payload($this->shift('pagi')->id.'|2026-11-10', [['code' => $emp->code, 'pin' => '482913']]));

        $this->assertSame('user', AuditLog::where('action', 'bookkeeping_entry_created')->value('actor_type'));

        auth('web')->logout();
        $this->actingAs($emp, 'employee');
        BookkeepingEntry::sole()->update(['transaksi' => 1_400_000]);

        $log = AuditLog::where('action', 'bookkeeping_entry_updated')->sole();
        $this->assertSame('employee', $log->actor_type);
        $this->assertSame($emp->code, $log->actor_label);
    }

    public function test_admin_cannot_open_outlet_form_and_is_sent_to_panel_from_home(): void
    {
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)->get('/input')->assertForbidden();
        $this->actingAs($admin)->get('/')->assertRedirect('/'.config('app.admin_path'));
    }

    public function test_user_login_redirects_by_role(): void
    {
        $this->tablet->update(['username' => 'keputih']);

        $this->post('/login', ['username' => 'keputih', 'password' => 'password'])->assertRedirect(route('input'));
        $this->assertAuthenticatedAs($this->tablet, 'web');
    }

    public function test_missed_night_shift_can_be_recapped_next_morning_but_is_flagged(): void
    {
        $emp = Employee::factory()->create();
        $this->schedule($emp, 'sore', '2026-11-10');
        $resolver = app(RecapShiftResolver::class);

        $this->travelTo('2026-11-11 01:30'); // masih masa rekap normal (23:00 + 180 menit)
        $open = collect($resolver->openShifts($this->outlet))->firstWhere('shift.name', 'sore');
        $this->assertFalse($open['late']);

        $this->travelTo('2026-11-11 09:00'); // lewat masa rekap → susulan
        $open = collect($resolver->openShifts($this->outlet))->firstWhere('shift.name', 'sore');
        $this->assertSame('2026-11-10', $open['date']);
        $this->assertTrue($open['late']);

        $this->actingAs($this->tablet)->post('/input', $this->payload($this->shift('sore')->id.'|2026-11-10', [['code' => $emp->code, 'pin' => '482913']]))
            ->assertSessionHasNoErrors();
        $entry = BookkeepingEntry::sole();
        $this->assertSame('2026-11-10', $entry->entry_date->toDateString());
        $this->assertTrue($entry->is_flagged);
        $this->assertStringContainsString('Rekap susulan', $entry->flag_reason);
    }

    public function test_late_recap_closes_at_the_configured_time(): void
    {
        $this->travelTo('2026-11-11 12:30');
        $names = collect(app(RecapShiftResolver::class)->openShifts($this->outlet))
            ->filter(fn (array $o) => $o['date'] === '2026-11-10')->pluck('shift.name')->all();
        $this->assertSame([], $names);

        config(['kasir.late_recap_until' => null]); // fitur susulan dimatikan
        $this->travelTo('2026-11-11 09:00');
        $this->assertSame([], collect(app(RecapShiftResolver::class)->openShifts($this->outlet))->filter(fn (array $o) => $o['date'] === '2026-11-10')->all());
    }
}
