<?php

namespace App\Services\Payroll;

use App\Models\Employee;
use Carbon\CarbonInterface;

/**
 * Rekap gaji satu karyawan pada satu rentang tanggal:
 * upah shift + bonus omset + tunjangan PIC + lembur disetujui − potongan telat ± penyesuaian manual.
 * Bila $paidAt terisi, angka diambil dari snapshot pembayaran (bukan dihitung ulang).
 */
final readonly class SalarySummary
{
    /**
     * @param  array<int, int>  $rateCounts  upah per shift => jumlah shift dengan upah itu
     * @param  list<array{date: string, outlet: string, shift: string, sales: int, amount: int}>  $bonusLines
     * @param  list<array{outlet: string, periods: int, amount: int}>  $picLines  amount = total untuk outlet itu
     * @param  list<array{date: string, outlet: string, shift: string, minutes: int, amount: int}>  $lateLines
     * @param  list<array{date: string, type: string, note: string, amount: int}>  $adjustmentLines  amount bertanda (potongan negatif)
     * @param  bool  $lateDeducts  false = potongan telat hanya informasi, tidak mengurangi total
     * @param  int  $mealPerShift  bagian tiap upah shift yang berupa uang makan/transport (sisanya gaji)
     * @param  array{salary: int, days: int, days_off: int, min_shifts: int, extra_shifts: int, extra_rate: int}|null  $monthly
     *                                                                                                                           gaji bulanan yang berlaku (null = upah per shift)
     * @param  list<array{date: string, outlet: string, shift: string, minutes: int, amount: int}>  $overtimeLines  lembur dadakan disetujui owner
     */
    public function __construct(
        public Employee $employee,
        public int $shiftCount,
        public array $rateCounts,
        public array $bonusLines,
        public ?CarbonInterface $paidAt = null,
        public array $picLines = [],
        public array $lateLines = [],
        public array $adjustmentLines = [],
        public bool $lateDeducts = true,
        public int $mealPerShift = 0,
        public ?array $monthly = null,
        public array $overtimeLines = [],
    ) {}

    /**
     * Upah kerja: gaji bulanan + shift kelebihan bila berlaku, selain itu jumlah shift × upah per shift.
     */
    public function shiftPay(): int
    {
        if ($this->monthly !== null) {
            return $this->monthly['salary'] + $this->monthly['extra_shifts'] * $this->monthly['extra_rate'];
        }

        $total = 0;
        foreach ($this->rateCounts as $rate => $count) {
            $total += $rate * $count;
        }

        return $total;
    }

    /**
     * Shift yang dibayar per shift (bulanan: hanya shift kelebihan).
     */
    public function paidShiftCount(): int
    {
        return $this->monthly !== null ? $this->monthly['extra_shifts'] : $this->shiftCount;
    }

    /**
     * Total uang makan/transport di dalam upah shift (shift yang dibayar per shift × bagian uang makan).
     */
    public function mealTotal(): int
    {
        return $this->paidShiftCount() * $this->mealPerShift;
    }

    /**
     * Mis. "24 × Rp50.000" atau "10 × Rp50.000 + 14 × Rp55.000" bila upah berubah di tengah rentang.
     * Gaji bulanan: "Bulanan Rp2.100.000 + 10 × Rp60.000".
     */
    public function rateLabel(): string
    {
        $rp = fn (int $n) => 'Rp'.number_format($n, 0, ',', '.');
        if ($this->monthly !== null) {
            return 'Bulanan '.$rp($this->monthly['salary'])
                .($this->monthly['extra_shifts'] > 0 ? ' + '.$this->monthly['extra_shifts'].' × '.$rp($this->monthly['extra_rate']) : '');
        }

        return collect($this->rateCounts)
            ->map(fn (int $count, int $rate) => $count.' × '.$rp($rate))
            ->implode(' + ') ?: '0 shift';
    }

    public function bonusShiftCount(): int
    {
        return count($this->bonusLines);
    }

    public function bonusTotal(): int
    {
        return array_sum(array_column($this->bonusLines, 'amount'));
    }

    public function picTotal(): int
    {
        return array_sum(array_column($this->picLines, 'amount'));
    }

    public function overtimeTotal(): int
    {
        return array_sum(array_column($this->overtimeLines, 'amount'));
    }

    public function overtimeMinutes(): int
    {
        return array_sum(array_column($this->overtimeLines, 'minutes'));
    }

    public function lateTotal(): int
    {
        return array_sum(array_column($this->lateLines, 'amount'));
    }

    /**
     * Potongan telat yang benar-benar mengurangi gaji (0 bila hanya informasi).
     */
    public function lateDeduction(): int
    {
        return $this->lateDeducts ? $this->lateTotal() : 0;
    }

    /**
     * Jumlah bersih penyesuaian manual (bonus − potongan), bisa negatif.
     */
    public function adjustmentTotal(): int
    {
        return array_sum(array_column($this->adjustmentLines, 'amount'));
    }

    /**
     * @return list<array{date: string, type: string, note: string, amount: int}>
     */
    public function adjustmentBonuses(): array
    {
        return array_values(array_filter($this->adjustmentLines, fn (array $l) => $l['amount'] > 0));
    }

    /**
     * @return list<array{date: string, type: string, note: string, amount: int}>
     */
    public function adjustmentDeductions(): array
    {
        return array_values(array_filter($this->adjustmentLines, fn (array $l) => $l['amount'] < 0));
    }

    public function earnings(): int
    {
        return $this->shiftPay() + $this->bonusTotal() + $this->picTotal() + $this->overtimeTotal()
            + array_sum(array_column($this->adjustmentBonuses(), 'amount'));
    }

    public function deductions(): int
    {
        return $this->lateDeduction() - array_sum(array_column($this->adjustmentDeductions(), 'amount'));
    }

    public function total(): int
    {
        return $this->earnings() - $this->deductions();
    }

    public function isEmpty(): bool
    {
        return $this->shiftCount === 0 && $this->picLines === [] && $this->lateLines === [] && $this->adjustmentLines === []
            && $this->overtimeLines === [];
    }

    public function isPaid(): bool
    {
        return $this->paidAt !== null;
    }
}
