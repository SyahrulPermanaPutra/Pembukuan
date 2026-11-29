<?php

namespace App\Services\Payroll;

use App\Models\Employee;
use Carbon\CarbonInterface;

/**
 * Rekap gaji satu karyawan pada satu rentang tanggal:
 * upah shift + bonus omset + tunjangan PIC − potongan telat ± penyesuaian manual.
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
    ) {}

    public function shiftPay(): int
    {
        $total = 0;
        foreach ($this->rateCounts as $rate => $count) {
            $total += $rate * $count;
        }

        return $total;
    }

    /**
     * Mis. "24 × Rp50.000" atau "10 × Rp50.000 + 14 × Rp55.000" bila upah berubah di tengah rentang.
     */
    public function rateLabel(): string
    {
        return collect($this->rateCounts)
            ->map(fn (int $count, int $rate) => $count.' × Rp'.number_format($rate, 0, ',', '.'))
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
        return $this->shiftPay() + $this->bonusTotal() + $this->picTotal()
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
        return $this->shiftCount === 0 && $this->picLines === [] && $this->lateLines === [] && $this->adjustmentLines === [];
    }

    public function isPaid(): bool
    {
        return $this->paidAt !== null;
    }
}
