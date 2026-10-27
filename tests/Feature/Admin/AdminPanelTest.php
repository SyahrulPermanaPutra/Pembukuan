<?php

namespace Tests\Feature\Admin;

use App\Enums\PinRequestStatus;
use App\Enums\ScheduleSlotStatus;
use App\Filament\Pages\EditScheduleDay;
use App\Filament\Pages\GenerateSchedule;
use App\Filament\Pages\PayrollSummary;
use App\Filament\Pages\StockKeepers;
use App\Filament\Resources\Outlets\Pages\EditOutlet;
use App\Filament\Resources\Outlets\RelationManagers\ShiftsRelationManager;
use App\Filament\Resources\PinChangeRequests\PinChangeRequestResource;
use App\Filament\Resources\StockCounts\Pages\ListStockCounts;
use App\Models\BookkeepingEntry;
use App\Models\Employee;
use App\Models\Outlet;
use App\Models\OutletShift;
use App\Models\PinChangeRequest;
use App\Models\ScheduleSlot;
use App\Models\StockCount;
use App\Models\StockItem;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Livewire\Livewire;
use Tests\TestCase;

class AdminPanelTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = User::factory()->admin()->create();
    }

    public function test_every_admin_page_renders(): void
    {
        $outlet = Outlet::factory()->withShifts()->create();
        $emp = Employee::factory()->inTeam($outlet)->create();
        ScheduleSlot::create(['outlet_id' => $outlet->id, 'outlet_shift_id' => $outlet->shifts()->value('id'), 'date' => today()->toDateString(), 'employee_id' => $emp->id, 'status' => ScheduleSlotStatus::Filled]);

        $base = '/'.config('app.admin_path');
        $this->actingAs($this->admin);

        foreach ([
            '', '/outlets', '/outlets/create', "/outlets/{$outlet->id}/edit", '/employees', '/employees/create',
            "/employees/{$emp->id}/edit", '/users', '/bookkeeping-entries', '/bookkeeping-entries/create',
            '/generate-schedule', '/jadwal', '/jadwal/edit?date='.today()->toDateString(), '/pemetaan-tim',
            '/pin-change-requests', '/schedule-notes', '/login-logs', '/audit-logs',
            '/request-periods', '/shift-change-requests', '/bonus-tiers', '/rekap-gaji',
            '/stock-items', '/stock-levels', '/penanggung-jawab-stok', '/stock-movements', '/stock-transfers', '/stock-counts', '/attendances',
        ] as $path) {
            $this->get($base.$path)->assertOk();
        }
    }

    public function test_non_admin_and_guest_cannot_open_panel(): void
    {
        $base = '/'.config('app.admin_path');

        $this->get($base)->assertRedirect(route('login'));
        $this->actingAs(User::factory()->admin()->create(['is_active' => false]))->get($base)->assertForbidden();
    }

    public function test_generate_page_builds_schedule(): void
    {
        Outlet::factory()->withShifts(capacity: 1)->create();

        Livewire::actingAs($this->admin)
            ->test(GenerateSchedule::class)
            ->fillForm(['year' => 2026, 'month' => 11, 'leave_quota' => 2])
            ->callAction('generate');

        $this->assertSame(60, ScheduleSlot::count());
    }

    public function test_manual_edit_changes_slot(): void
    {
        $outlet = Outlet::factory()->withShifts(capacity: 1)->create();
        $emp = Employee::factory()->create();
        $slot = ScheduleSlot::create(['outlet_id' => $outlet->id, 'outlet_shift_id' => $outlet->shifts()->value('id'), 'date' => '2026-11-10', 'status' => ScheduleSlotStatus::Empty]);

        Livewire::actingAs($this->admin)
            ->withQueryParams(['date' => '2026-11-10'])
            ->test(EditScheduleDay::class)
            ->set("assignments.{$slot->id}", (string) $emp->id)
            ->call('save');

        $this->assertSame($emp->id, $slot->fresh()->employee_id);
        $this->assertSame('admin', $slot->fresh()->adjusted_by);
    }

    public function test_pin_approval_activates_new_pin(): void
    {
        $emp = Employee::factory()->create();
        $request = PinChangeRequest::create(['employee_id' => $emp->id, 'new_pin_hash' => Hash::make('739152'), 'status' => PinRequestStatus::Pending]);

        $this->actingAs($this->admin);
        PinChangeRequestResource::decide($request, PinRequestStatus::Approved);

        $this->assertTrue(Hash::check('739152', $emp->fresh()->pin));
        $this->assertSame(PinRequestStatus::Approved, $request->fresh()->status);
    }

    public function test_payroll_summary_shows_salary_and_admin_can_print_and_change_rate(): void
    {
        $outlet = Outlet::factory()->withShifts()->create();
        $emp = Employee::factory()->create(['code' => 'RMA']);
        $entry = BookkeepingEntry::create(['outlet_id' => $outlet->id, 'outlet_shift_id' => $outlet->shifts()->value('id'), 'entry_date' => '2026-11-03', 'employee_id' => $emp->id, 'transaksi' => 0]);
        $entry->participants()->create(['employee_id' => $emp->id, 'outlet_shift_id' => $entry->outlet_shift_id, 'work_date' => '2026-11-03']);
        config(['payroll.default_shift_rate' => 50_000]);

        Livewire::actingAs($this->admin)
            ->withQueryParams(['from' => '2026-11-01', 'to' => '2026-11-30'])
            ->test(PayrollSummary::class)
            ->assertSee('RMA')
            ->assertSee('Rp50.000')
            ->callAction('shiftRate', ['amount' => 60_000, 'effective_from' => '2026-11-01'])
            ->assertSee('Rp60.000');

        $this->actingAs($this->admin)
            ->get(route('payslips.print', ['employee' => $emp, 'from' => '2026-11-01', 'to' => '2026-11-30']))
            ->assertOk()->assertSee('Rp60.000');
    }

    public function test_admin_can_count_stock_for_any_outlet_from_the_panel(): void
    {
        $outlet = Outlet::factory()->create();
        $gula = StockItem::factory()->create();

        Livewire::actingAs($this->admin)
            ->test(ListStockCounts::class)
            ->callAction('adminCount', ['outlet_id' => $outlet->id, 'count_date' => today()->toDateString(), 'items' => [$gula->id => 7]]);

        $count = StockCount::sole();
        $this->assertSame($this->admin->id, $count->user_id);
        $this->assertSame(7.0, $count->items()->sole()->physical_quantity);
    }

    public function test_shift_in_use_cannot_be_deleted(): void
    {
        $outlet = Outlet::factory()->withShifts()->create();
        $pagi = $outlet->shifts()->where('name', 'pagi')->first();
        ScheduleSlot::create(['outlet_id' => $outlet->id, 'outlet_shift_id' => $pagi->id, 'date' => today()->toDateString(), 'status' => ScheduleSlotStatus::Empty]);

        Livewire::actingAs($this->admin)
            ->test(ShiftsRelationManager::class, ['ownerRecord' => $outlet, 'pageClass' => EditOutlet::class])
            ->assertTableActionDisabled('delete', $pagi);

        $this->assertTrue($pagi->isInUse());
        $this->assertModelExists($pagi);
    }

    public function test_admin_sets_when_recap_opens_per_shift(): void
    {
        $outlet = Outlet::factory()->withShifts()->create();
        $sore = $outlet->shifts()->where('name', 'sore')->first();

        Livewire::actingAs($this->admin)
            ->test(ShiftsRelationManager::class, ['ownerRecord' => $outlet, 'pageClass' => EditOutlet::class])
            ->assertSee('Rekap dibuka')
            ->callTableAction('edit', $sore, ['recap_opens_before_end_minutes' => OutletShift::RECAP_FROM_START])
            ->assertHasNoTableActionErrors();

        $this->assertSame(OutletShift::RECAP_FROM_START, $sore->fresh()->recap_opens_before_end_minutes);
    }

    public function test_inactive_admin_cannot_open_payslips(): void
    {
        $emp = Employee::factory()->create();
        $this->admin->update(['is_active' => false]);

        $this->actingAs($this->admin)->get(route('payslips.print', $emp))->assertForbidden();
    }

    public function test_stock_keeper_role_can_be_assigned_from_the_matrix(): void
    {
        $outlet = Outlet::factory()->create();
        $emp = Employee::factory()->create();

        Livewire::actingAs($this->admin)
            ->test(StockKeepers::class)
            ->assertSee($emp->code)
            ->call('updateTableColumnState', "keeper_{$outlet->id}", (string) $emp->getKey(), true);

        $this->assertTrue($emp->fresh()->isStockKeeperAt($outlet));
        $this->assertSame(1, $outlet->stockKeepers()->count());
    }

    public function test_login_is_limited_to_the_matching_portal_domain(): void
    {
        config(['app.domains.karyawan' => 'karyawan.example.test', 'app.domains.admin' => 'admin.example.test']);
        $this->admin->update(['password' => 'admin-pass-123']);

        $this->post('http://karyawan.example.test/login', ['username' => $this->admin->username, 'password' => 'admin-pass-123'])
            ->assertSessionHasErrors('username');
        $this->assertGuest('web');

        $this->post('http://admin.example.test/login', ['username' => $this->admin->username, 'password' => 'admin-pass-123'])
            ->assertSessionHasNoErrors();
        $this->assertAuthenticatedAs($this->admin, 'web');
    }
}
