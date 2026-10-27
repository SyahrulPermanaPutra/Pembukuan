<?php

namespace Tests\Feature\Payroll;

use App\Models\BonusTier;
use App\Models\BookkeepingEntry;
use App\Models\Employee;
use App\Models\Outlet;
use App\Models\PayrollPayment;
use App\Models\ShiftRate;
use App\Models\User;
use App\Services\Payroll\PayrollCalculator;
use App\Services\Payroll\SalarySummary;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class PayrollCalculatorTest extends TestCase
{
    use RefreshDatabase;

    private Outlet $outlet;

    private PayrollCalculator $calculator;

    protected function setUp(): void
    {
        parent::setUp();
        config(['payroll.default_shift_rate' => 50_000]);
        $this->outlet = Outlet::factory()->withShifts()->create();
        $this->calculator = app(PayrollCalculator::class);
    }

    /**
     * Rekap satu shift dengan petugas tertentu.
     *
     * @param  list<Employee>  $staff
     */
    private function recap(string $date, array $staff, int $sales, int $received, string $shift = 'pagi'): BookkeepingEntry
    {
        $shiftId = $this->outlet->shifts()->where('name', $shift)->value('id');
        $entry = BookkeepingEntry::create([
            'outlet_id' => $this->outlet->id, 'outlet_shift_id' => $shiftId, 'entry_date' => $date,
            'employee_id' => $staff[0]->id, 'transaksi' => $sales, 'cash' => $received,
        ]);
        foreach ($staff as $e) {
            $entry->participants()->create(['employee_id' => $e->id, 'outlet_shift_id' => $shiftId, 'work_date' => $date, 'confirmed_at' => now()]);
        }

        return $entry;
    }

    private function november(Employee $employee): SalarySummary
    {
        return $this->calculator->summarizeFor($employee, CarbonImmutable::parse('2026-11-01'), CarbonImmutable::parse('2026-11-30'));
    }

    public function test_total_is_shift_pay_plus_bonus(): void
    {
        $rma = Employee::factory()->create(['code' => 'RMA']);
        BonusTier::factory()->create(['min_sales' => 3_000_000, 'amount' => 20_000]);
        foreach (range(1, 24) as $day) {
            $sales = $day <= 14 ? 3_500_000 : 1_000_000; // 14 shift capai target → 14 × 20rb = 280rb
            $this->recap(sprintf('2026-11-%02d', $day), [$rma], $sales, $sales);
        }

        $summary = $this->november($rma);

        $this->assertSame(24, $summary->shiftCount);
        $this->assertSame(1_200_000, $summary->shiftPay());
        $this->assertSame(14, $summary->bonusShiftCount());
        $this->assertSame(280_000, $summary->bonusTotal());
        $this->assertSame(1_480_000, $summary->total());
    }

    public function test_each_staff_on_a_shift_is_paid_and_gets_the_bonus(): void
    {
        [$a, $b] = Employee::factory()->count(2)->create();
        BonusTier::factory()->create(['min_sales' => 2_000_000, 'amount' => 10_000]);
        $this->recap('2026-11-03', [$a, $b], 2_500_000, 2_500_000);

        foreach ([$a, $b] as $e) {
            $summary = $this->november($e);
            $this->assertSame(1, $summary->shiftCount);
            $this->assertSame(10_000, $summary->bonusTotal());
            $this->assertSame(60_000, $summary->total());
        }
    }

    public function test_highest_reached_tier_applies_and_outlet_tiers_override_global(): void
    {
        $emp = Employee::factory()->create();
        BonusTier::factory()->create(['min_sales' => 2_000_000, 'amount' => 10_000]);
        BonusTier::factory()->create(['min_sales' => 3_000_000, 'amount' => 20_000]);
        $this->recap('2026-11-03', [$emp], 3_200_000, 3_200_000);
        $this->assertSame(20_000, $this->november($emp)->bonusTotal());

        BonusTier::factory()->create(['outlet_id' => $this->outlet->id, 'min_sales' => 3_000_000, 'amount' => 5_000]);
        $this->assertSame(5_000, $this->november($emp)->bonusTotal());
    }

    public function test_inactive_tiers_are_ignored(): void
    {
        $emp = Employee::factory()->create();
        BonusTier::factory()->create(['min_sales' => 2_000_000, 'amount' => 10_000, 'is_active' => false]);
        $this->recap('2026-11-03', [$emp], 2_500_000, 2_500_000);

        $this->assertSame(0, $this->november($emp)->bonusTotal());
    }

    public function test_minus_selisih_is_subtracted_from_sales_before_checking_the_target(): void
    {
        $emp = Employee::factory()->create();
        BonusTier::factory()->create(['min_sales' => 2_100_000, 'amount' => 20_000]);
        $this->recap('2026-11-03', [$emp], 2_100_000, 2_050_000); // 2.100.000 − 50.000 = 2.050.000 → tidak tercapai
        $this->recap('2026-11-04', [$emp], 2_150_000, 2_100_000); // 2.150.000 − 50.000 = 2.100.000 → tercapai
        $this->recap('2026-11-05', [$emp], 2_000_000, 2_200_000); // selisih lebih tidak menambah omset → tidak tercapai

        $summary = $this->november($emp);
        $this->assertSame(3, $summary->shiftCount);
        $this->assertSame(20_000, $summary->bonusTotal());
        $this->assertSame([['2026-11-04', 2_100_000, 50_000]], array_map(fn ($l) => [$l['date'], $l['sales'], $l['minus']], $summary->bonusLines));
    }

    public function test_bonus_is_one_tier_not_the_sum_of_lower_tiers(): void
    {
        $emp = Employee::factory()->create();
        BonusTier::factory()->create(['min_sales' => 2_100_000, 'amount' => 20_000]);
        BonusTier::factory()->create(['min_sales' => 2_600_000, 'amount' => 30_000]);
        BonusTier::factory()->create(['min_sales' => 3_100_000, 'amount' => 40_000]);
        $this->recap('2026-11-03', [$emp], 3_100_000, 3_100_000); // tepat 3.100.000 → 40rb saja
        $this->recap('2026-11-04', [$emp], 3_600_000, 3_600_000); // di atas tingkat tertinggi → 40rb
        $this->recap('2026-11-05', [$emp], 2_700_000, 2_700_000); // → 30rb
        $this->recap('2026-11-06', [$emp], 3_150_000, 3_050_000); // 3.150.000 − 100.000 = 3.050.000 → turun ke 30rb

        $this->assertSame([40_000, 40_000, 30_000, 30_000], array_column($this->november($emp)->bonusLines, 'amount'));
        $this->assertSame(140_000, $this->november($emp)->bonusTotal());
    }

    public function test_only_shifts_inside_the_range_are_counted(): void
    {
        $emp = Employee::factory()->create();
        $this->recap('2026-10-31', [$emp], 1_000_000, 1_000_000);
        $this->recap('2026-11-30', [$emp], 1_000_000, 1_000_000);
        $this->recap('2026-12-01', [$emp], 1_000_000, 1_000_000);

        $this->assertSame(1, $this->november($emp)->shiftCount);
    }

    public function test_shift_rate_applies_from_its_effective_date_only(): void
    {
        $emp = Employee::factory()->create();
        $this->recap('2026-11-03', [$emp], 1_000_000, 1_000_000);
        $this->recap('2026-11-20', [$emp], 1_000_000, 1_000_000);
        ShiftRate::create(['amount' => 55_000, 'effective_from' => '2026-11-15']);

        $summary = $this->november($emp);
        $this->assertSame(105_000, $summary->shiftPay()); // 50rb (sebelum 15 Nov) + 55rb
        $this->assertSame('1 × Rp50.000 + 1 × Rp55.000', $summary->rateLabel());
    }

    public function test_flagged_recaps_are_excluded_until_reviewed(): void
    {
        $emp = Employee::factory()->create();
        BonusTier::factory()->create(['min_sales' => 2_000_000, 'amount' => 10_000]);
        $this->recap('2026-11-03', [$emp], 2_500_000, 2_500_000);
        $flagged = $this->recap('2026-11-04', [$emp], 2_500_000, 2_500_000);
        $flagged->update(['is_flagged' => true, 'flag_reason' => 'Petugas tidak terjadwal']);

        $from = CarbonImmutable::parse('2026-11-01');
        $to = CarbonImmutable::parse('2026-11-30');
        $this->assertSame(1, $this->november($emp)->shiftCount);
        $this->assertSame(10_000, $this->november($emp)->bonusTotal());
        $this->assertSame(1, $this->calculator->flaggedCount($from, $to));

        $flagged->update(['is_flagged' => false]);
        $this->assertSame(2, $this->november($emp)->shiftCount);
    }

    public function test_mark_paid_keeps_a_snapshot_and_locks_the_recaps(): void
    {
        $this->travelTo('2026-12-05 10:00');
        $emp = Employee::factory()->create();
        $entry = $this->recap('2026-11-03', [$emp], 1_000_000, 1_000_000);
        $from = CarbonImmutable::parse('2026-11-01');
        $to = CarbonImmutable::parse('2026-11-30');

        $this->assertSame(1, $this->calculator->markPaid($from, $to, User::factory()->admin()->create()));

        // Upah naik sesudahnya tidak mengubah slip yang sudah dibayar.
        ShiftRate::create(['amount' => 80_000, 'effective_from' => '2026-12-01']);
        $summary = $this->november($emp);
        $this->assertTrue($summary->isPaid());
        $this->assertSame(50_000, $summary->total());
        $this->assertSame(50_000, PayrollPayment::sole()->total);

        // Rekap di rentang yang sudah dibayar terkunci.
        try {
            $entry->update(['transaksi' => 9_000_000]);
            $this->fail('Rekap yang sudah dibayar harus terkunci.');
        } catch (ValidationException) {
        }
        $this->assertSame(1_000_000, (int) $entry->fresh()->transaksi);

        $this->expectException(ValidationException::class);
        $this->calculator->markPaid(CarbonImmutable::parse('2026-11-15'), CarbonImmutable::parse('2026-12-01'), User::factory()->admin()->create());
    }

    public function test_cannot_mark_paid_with_unreviewed_recaps_or_unfinished_range(): void
    {
        $this->travelTo('2026-12-05 10:00');
        $emp = Employee::factory()->create();
        $this->recap('2026-11-03', [$emp], 1_000_000, 1_000_000)->update(['is_flagged' => true]);
        $admin = User::factory()->admin()->create();

        try {
            $this->calculator->markPaid(CarbonImmutable::parse('2026-11-01'), CarbonImmutable::parse('2026-11-30'), $admin);
            $this->fail('Rekap bertanda harus ditinjau dulu.');
        } catch (ValidationException) {
        }

        $this->expectException(ValidationException::class);
        $this->calculator->markPaid(CarbonImmutable::parse('2026-12-01'), CarbonImmutable::parse('2026-12-31'), $admin);
    }

    public function test_summarize_lists_only_employees_with_shifts_ordered_by_code(): void
    {
        $b = Employee::factory()->create(['code' => 'BBB']);
        $a = Employee::factory()->create(['code' => 'AAA']);
        Employee::factory()->create(['code' => 'CCC']); // tanpa shift
        $this->recap('2026-11-03', [$b, $a], 1_000_000, 1_000_000);

        $codes = $this->calculator->summarize(CarbonImmutable::parse('2026-11-01'), CarbonImmutable::parse('2026-11-30'))
            ->map(fn (SalarySummary $s) => $s->employee->code)->all();

        $this->assertSame(['AAA', 'BBB'], $codes);
    }

    public function test_resolve_range_defaults_to_current_month_swaps_and_caps(): void
    {
        $this->travelTo('2026-11-15 10:00');

        [$from, $to] = PayrollCalculator::resolveRange(null, 'bukan-tanggal');
        $this->assertSame(['2026-11-01', '2026-11-30'], [$from->toDateString(), $to->toDateString()]);

        [$from, $to] = PayrollCalculator::resolveRange('2026-11-30', '2026-11-01');
        $this->assertSame(['2026-11-01', '2026-11-30'], [$from->toDateString(), $to->toDateString()]);

        [$from, $to] = PayrollCalculator::resolveRange('2026-01-01', '2026-12-31');
        $this->assertSame(PayrollCalculator::MAX_RANGE_DAYS - 1, (int) $from->diffInDays($to));
    }
}
