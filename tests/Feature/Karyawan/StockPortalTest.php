<?php

namespace Tests\Feature\Karyawan;

use App\Enums\ScheduleSlotStatus;
use App\Enums\StockTransferStatus;
use App\Models\Employee;
use App\Models\Outlet;
use App\Models\ScheduleSlot;
use App\Models\StockCount;
use App\Models\StockItem;
use App\Models\StockLevel;
use App\Models\StockTransfer;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class StockPortalTest extends TestCase
{
    use RefreshDatabase;

    private Outlet $outlet;

    private Employee $employee;

    private StockItem $gula;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-11-04 10:00'); // Rabu (di luar hari & masa susulan opname)
        $this->outlet = Outlet::factory()->withShifts()->create();
        $this->employee = Employee::factory()->fulltimeAt($this->outlet)->stockKeeperAt($this->outlet)->create();
        $this->gula = StockItem::factory()->create(['name' => 'Gula Aren', 'unit' => 'kg']);
        $this->actingAs($this->employee, 'employee');
    }

    private function stock(?Outlet $outlet = null): float
    {
        return StockLevel::where('outlet_id', ($outlet ?? $this->outlet)->id)->where('stock_item_id', $this->gula->id)->sole()->quantity;
    }

    public function test_stock_pages_render_for_todays_outlet(): void
    {
        $other = Outlet::factory()->withShifts()->create();
        $this->employee->stockOutlets()->attach($other);
        ScheduleSlot::create(['outlet_id' => $other->id, 'outlet_shift_id' => $other->shifts()->value('id'), 'date' => today()->toDateString(), 'employee_id' => $this->employee->id, 'status' => ScheduleSlotStatus::Filled]);

        $this->get('/karyawan/stok')->assertOk()->assertSee('Gula Aren')->assertSee('Stok '.$other->shortName());
        foreach (['/karyawan/stok/pemakaian', '/karyawan/stok/masuk', '/karyawan/stok/transfer', '/karyawan/stok/opname'] as $path) {
            $this->get($path)->assertOk();
        }
    }

    public function test_employee_records_incoming_and_usage(): void
    {
        $this->post('/karyawan/stok/masuk', ['outlet_id' => $this->outlet->id, 'date' => today()->toDateString(), 'items' => [$this->gula->id => '10']])
            ->assertRedirect(route('karyawan.stock.index', ['outlet' => $this->outlet->id]));
        $this->post('/karyawan/stok/pemakaian', ['outlet_id' => $this->outlet->id, 'date' => today()->subDay()->toDateString(), 'items' => [$this->gula->id => '1.5']])
            ->assertRedirect();

        $this->assertSame(8.5, $this->stock());
    }

    public function test_usage_over_stock_and_old_dates_are_rejected(): void
    {
        $this->from('/karyawan/stok/pemakaian')
            ->post('/karyawan/stok/pemakaian', ['outlet_id' => $this->outlet->id, 'date' => today()->toDateString(), 'items' => [$this->gula->id => 1]])
            ->assertRedirect('/karyawan/stok/pemakaian')->assertSessionHasErrors('items');

        $this->post('/karyawan/stok/masuk', ['outlet_id' => $this->outlet->id, 'date' => today()->subDays(5)->toDateString(), 'items' => [$this->gula->id => 1]])
            ->assertSessionHasErrors('date');
        $this->assertSame(0.0, $this->stock());
    }

    public function test_transfer_flow_between_outlets(): void
    {
        $other = Outlet::factory()->create();
        $this->post('/karyawan/stok/masuk', ['outlet_id' => $this->outlet->id, 'date' => today()->toDateString(), 'items' => [$this->gula->id => 5]]);

        $this->post('/karyawan/stok/transfer', ['from_outlet_id' => $this->outlet->id, 'to_outlet_id' => $other->id, 'items' => [$this->gula->id => 2]])
            ->assertRedirect();
        $transfer = StockTransfer::sole();

        $receiver = Employee::factory()->fulltimeAt($other)->stockKeeperAt($other)->create();
        $this->actingAs($receiver, 'employee')->get('/karyawan/stok?outlet='.$other->id)->assertSee('Barang menunggu diterima');
        $this->post("/karyawan/stok/transfer/{$transfer->id}/terima")->assertRedirect();

        $this->assertSame(3.0, $this->stock());
        $this->assertSame(2.0, $this->stock($other));
        $this->assertSame(StockTransferStatus::Received, $transfer->fresh()->status);
    }

    public function test_non_keeper_cannot_open_or_post_stock_of_any_outlet(): void
    {
        $other = Outlet::factory()->create();
        $stranger = Employee::factory()->fulltimeAt($other)->create();
        $this->actingAs($stranger, 'employee');

        $this->get('/karyawan/jadwal')->assertOk()->assertDontSee(route('karyawan.stock.index'));
        $this->get('/karyawan/stok')->assertForbidden();
        $this->post('/karyawan/stok/masuk', ['outlet_id' => $this->outlet->id, 'date' => today()->toDateString(), 'items' => [$this->gula->id => 5]])
            ->assertForbidden();

        // Penanggung jawab outlet A tidak bisa memakai ?outlet= untuk outlet B.
        $this->actingAs($this->employee, 'employee');
        $this->get('/karyawan/stok?outlet='.$other->id)->assertOk()->assertSee('Stok '.$this->outlet->shortName());
        $this->post('/karyawan/stok/opname', ['outlet_id' => $other->id, 'items' => [$this->gula->id => 1]])->assertForbidden();
        $this->assertSame(0.0, $this->stock());
    }

    public function test_missed_count_can_be_caught_up_within_grace_days(): void
    {
        $this->travelTo('2026-11-10 10:00'); // Selasa, 2 hari setelah Minggu 8 Nov
        $this->get('/karyawan/stok/opname')->assertOk()->assertSee('Opname susulan');
        $this->post('/karyawan/stok/opname', ['outlet_id' => $this->outlet->id, 'items' => [$this->gula->id => 1]])->assertRedirect();
        $this->assertSame('2026-11-10', StockCount::sole()->count_date->toDateString());

        // Sudah opname minggu ini → tidak dibuka lagi sampai Minggu berikutnya.
        $this->travelTo('2026-11-11 09:00');
        $this->get('/karyawan/stok/opname')->assertSee('Stok opname dilakukan setiap hari Minggu');
    }

    public function test_count_only_on_count_day_and_hides_system_quantity(): void
    {
        $this->post('/karyawan/stok/opname', ['outlet_id' => $this->outlet->id, 'items' => [$this->gula->id => 3]])
            ->assertSessionHasErrors('items');

        $this->travelTo('2026-11-08 10:00'); // Minggu
        $this->get('/karyawan/stok/opname')->assertOk()->assertSee('Hitung fisik semua barang')->assertDontSee('Catatan</th>', false);
        $this->post('/karyawan/stok/opname', ['outlet_id' => $this->outlet->id, 'items' => [$this->gula->id => 3]])
            ->assertRedirect(route('karyawan.stock.count', ['outlet' => $this->outlet->id]));

        $this->assertSame(3.0, StockCount::sole()->items()->sole()->difference);
        $this->get('/karyawan/stok/opname')->assertSee('Hasil opname hari ini')->assertSee('+3');
    }
}
