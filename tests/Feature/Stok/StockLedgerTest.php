<?php

namespace Tests\Feature\Stok;

use App\Enums\StockMovementType;
use App\Enums\StockTransferStatus;
use App\Models\Employee;
use App\Models\Outlet;
use App\Models\StockItem;
use App\Models\StockLevel;
use App\Models\StockMovement;
use App\Models\User;
use App\Services\Stok\StockLedger;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class StockLedgerTest extends TestCase
{
    use RefreshDatabase;

    private StockLedger $ledger;

    private Outlet $outlet;

    private Employee $employee;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-11-01 09:00'); // Minggu
        $this->ledger = app(StockLedger::class);
        $this->outlet = Outlet::factory()->create();
        $this->employee = Employee::factory()->stockKeeperAt($this->outlet)->create();
    }

    private function stockOf(StockItem $item, ?Outlet $outlet = null): float
    {
        return StockLevel::where('outlet_id', ($outlet ?? $this->outlet)->id)->where('stock_item_id', $item->id)->sole()->quantity;
    }

    private function receive(StockItem $item, float $qty): void
    {
        $this->ledger->record($this->outlet, StockMovementType::In, today(), [$item->id => $qty], $this->employee);
    }

    public function test_new_items_and_outlets_get_stock_rows_with_default_minimum(): void
    {
        $item = StockItem::factory()->minimum(5)->create();
        $second = Outlet::factory()->create();

        $this->assertSame(2, $item->levels()->count());
        $this->assertSame(5.0, StockLevel::where('outlet_id', $second->id)->sole()->min_quantity);
    }

    public function test_incoming_and_usage_change_stock_and_are_logged(): void
    {
        $gula = StockItem::factory()->create();
        $this->receive($gula, 10);
        $this->ledger->record($this->outlet, StockMovementType::Usage, today(), [$gula->id => '2.5', 999 => ''], $this->employee);

        $this->assertSame(7.5, $this->stockOf($gula));
        $this->assertSame([10.0, -2.5], StockMovement::orderBy('id')->get()->pluck('quantity')->all());
    }

    public function test_usage_cannot_exceed_recorded_stock(): void
    {
        $gula = StockItem::factory()->create();
        $this->receive($gula, 1);

        $this->expectException(ValidationException::class);
        $this->ledger->record($this->outlet, StockMovementType::Usage, today(), [$gula->id => 2], $this->employee);
    }

    public function test_inactive_items_are_rejected(): void
    {
        $old = StockItem::factory()->create(['is_active' => false]);

        $this->expectException(ValidationException::class);
        $this->receive($old, 3);
    }

    public function test_employee_can_cancel_own_entry_from_today(): void
    {
        $gula = StockItem::factory()->create();
        $this->receive($gula, 10);
        $this->ledger->record($this->outlet, StockMovementType::Usage, today(), [$gula->id => 4], $this->employee);
        $usage = StockMovement::where('type', StockMovementType::Usage)->sole();

        $this->ledger->cancel($usage, $this->employee);

        $this->assertSame(10.0, $this->stockOf($gula));
        $this->assertModelMissing($usage);
    }

    public function test_cannot_cancel_someone_elses_entry(): void
    {
        $gula = StockItem::factory()->create();
        $this->receive($gula, 10);

        $this->expectException(ValidationException::class);
        $this->ledger->cancel(StockMovement::sole(), Employee::factory()->create());
    }

    public function test_transfer_moves_stock_only_after_it_is_received(): void
    {
        $gula = StockItem::factory()->create();
        $other = Outlet::factory()->create();
        $this->receive($gula, 10);

        $transfer = $this->ledger->sendTransfer($this->outlet, $other, [$gula->id => 3], $this->employee);
        $this->assertSame(7.0, $this->stockOf($gula));
        $this->assertSame(0.0, $this->stockOf($gula, $other));

        $this->ledger->receiveTransfer($transfer, Employee::factory()->stockKeeperAt($other)->create());
        $this->assertSame(3.0, $this->stockOf($gula, $other));
        $this->assertSame(StockTransferStatus::Received, $transfer->fresh()->status);

        $this->expectException(ValidationException::class);
        $this->ledger->receiveTransfer($transfer, $this->employee); // tidak bisa diterima dua kali
    }

    public function test_cancelled_transfer_returns_stock_to_sender(): void
    {
        $gula = StockItem::factory()->create();
        $other = Outlet::factory()->create();
        $this->receive($gula, 10);
        $transfer = $this->ledger->sendTransfer($this->outlet, $other, [$gula->id => 3], $this->employee);

        $this->ledger->cancelTransfer($transfer, $this->employee);

        $this->assertSame(10.0, $this->stockOf($gula));
        $this->assertSame(0.0, $this->stockOf($gula, $other));
        $this->assertSame(StockTransferStatus::Cancelled, $transfer->fresh()->status);
    }

    public function test_cannot_transfer_more_than_available(): void
    {
        $gula = StockItem::factory()->create();
        $this->receive($gula, 1);

        $this->expectException(ValidationException::class);
        $this->ledger->sendTransfer($this->outlet, Outlet::factory()->create(), [$gula->id => 5], $this->employee);
    }

    public function test_count_records_difference_and_usage_since_previous_count(): void
    {
        [$gula, $cup] = StockItem::factory()->count(2)->create();
        $this->receive($gula, 10);
        $this->receive($cup, 50);
        $this->ledger->record($this->outlet, StockMovementType::Usage, today(), [$gula->id => 3, $cup->id => 20], $this->employee);

        $count = $this->ledger->submitCount($this->outlet, today(), [$gula->id => 6, $cup->id => 30], $this->employee);

        $gulaLine = $count->items()->where('stock_item_id', $gula->id)->sole();
        $this->assertSame(3.0, $gulaLine->usage_quantity);
        $this->assertSame(7.0, $gulaLine->system_quantity);
        $this->assertSame(-1.0, $gulaLine->difference);
        $this->assertSame(0.0, $count->items()->where('stock_item_id', $cup->id)->sole()->difference);
        $this->assertSame(6.0, $this->stockOf($gula)); // stok mengikuti fisik
        $this->assertSame(1, StockMovement::where('type', StockMovementType::Count)->count());

        // Opname berikutnya hanya menghitung pemakaian setelah opname ini.
        $this->travelTo('2026-11-08 09:00');
        $this->ledger->record($this->outlet, StockMovementType::Usage, today(), [$gula->id => 1], $this->employee);
        $next = $this->ledger->submitCount($this->outlet, today(), [$gula->id => 5, $cup->id => 30], $this->employee);
        $this->assertSame(1.0, $next->items()->where('stock_item_id', $gula->id)->sole()->usage_quantity);
    }

    public function test_count_requires_every_active_item_and_only_once_per_day(): void
    {
        [$gula, $cup] = StockItem::factory()->count(2)->create();

        try {
            $this->ledger->submitCount($this->outlet, today(), [$gula->id => 1], $this->employee);
            $this->fail('Opname tanpa semua barang harus ditolak.');
        } catch (ValidationException) {
        }

        $this->ledger->submitCount($this->outlet, today(), [$gula->id => 1, $cup->id => 0], $this->employee);

        $this->expectException(ValidationException::class);
        $this->ledger->submitCount($this->outlet, today(), [$gula->id => 1, $cup->id => 0], $this->employee);
    }

    public function test_admin_adjustment_sets_stock_and_logs_difference(): void
    {
        $gula = StockItem::factory()->create();
        $level = StockLevel::where('outlet_id', $this->outlet->id)->where('stock_item_id', $gula->id)->sole();

        $this->ledger->adjust($level, 12.5, User::factory()->admin()->create(), 'Stok awal');

        $this->assertSame(12.5, $this->stockOf($gula));
        $this->assertSame(12.5, StockMovement::where('type', StockMovementType::Adjustment)->sole()->quantity);
    }

    public function test_only_stock_keepers_of_the_outlet_can_change_its_stock(): void
    {
        $gula = StockItem::factory()->create();
        $stranger = Employee::factory()->create();

        try {
            $this->ledger->record($this->outlet, StockMovementType::In, today(), [$gula->id => 5], $stranger);
            $this->fail('Bukan penanggung jawab harus ditolak.');
        } catch (ValidationException) {
        }
        try {
            $this->ledger->submitCount($this->outlet, today(), [$gula->id => 5], $stranger);
            $this->fail('Opname oleh bukan penanggung jawab harus ditolak.');
        } catch (ValidationException) {
        }

        $this->assertSame(0.0, $this->stockOf($gula));
        // Admin tetap boleh (mis. opname susulan dari panel).
        $this->ledger->submitCount($this->outlet, today(), [$gula->id => 5], User::factory()->admin()->create());
        $this->assertSame(5.0, $this->stockOf($gula));
    }

    public function test_transfer_must_be_received_by_another_keeper_of_the_destination(): void
    {
        $gula = StockItem::factory()->create();
        $other = Outlet::factory()->create();
        $this->employee->stockOutlets()->attach($other); // penanggung jawab dua outlet
        $this->receive($gula, 10);
        $transfer = $this->ledger->sendTransfer($this->outlet, $other, [$gula->id => 3], $this->employee);

        foreach ([$this->employee, Employee::factory()->stockKeeperAt($this->outlet)->create()] as $notAllowed) {
            try {
                $this->ledger->receiveTransfer($transfer, $notAllowed);
                $this->fail('Pengirim sendiri / bukan penanggung jawab tujuan tidak boleh menerima.');
            } catch (ValidationException) {
            }
        }

        $this->ledger->receiveTransfer($transfer, Employee::factory()->stockKeeperAt($other)->create());
        $this->assertSame(3.0, $this->stockOf($gula, $other));
    }

    public function test_movements_remember_the_shift(): void
    {
        $outlet = Outlet::factory()->withShifts()->create();
        $this->employee->stockOutlets()->attach($outlet);
        $gula = StockItem::factory()->create();
        $sore = $outlet->shifts()->where('name', 'sore')->value('id');

        $this->ledger->record($outlet, StockMovementType::In, today(), [$gula->id => 5], $this->employee, null, $sore);
        $this->travelTo('2026-11-01 10:00'); // shift pagi sedang berjalan
        $this->ledger->record($outlet, StockMovementType::Usage, today(), [$gula->id => 1], $this->employee);

        $this->assertSame($sore, StockMovement::where('type', StockMovementType::In)->sole()->outlet_shift_id);
        $this->assertSame($outlet->shifts()->where('name', 'pagi')->value('id'), StockMovement::where('type', StockMovementType::Usage)->sole()->outlet_shift_id);
    }

    public function test_low_scope_flags_stock_at_or_below_minimum(): void
    {
        $gula = StockItem::factory()->minimum(5)->create();
        StockItem::factory()->create(); // tanpa minimum → tidak pernah menipis
        $this->receive($gula, 5);

        $this->assertSame(1, StockLevel::low()->count());
        $this->receive($gula, 1);
        $this->assertSame(0, StockLevel::low()->count());
    }
}
