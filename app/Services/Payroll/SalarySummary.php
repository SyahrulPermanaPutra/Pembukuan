<?php

namespace App\Services\Payroll;

use App\Models\Employee;
use Carbon\CarbonInterface;

/**
 * Rekap gaji satu karyawan pada satu rentang tanggal: upah shift + bonus omset.
 * Bila $paidAt terisi, angka diambil dari snapshot pembayaran (bukan dihitung ulang).
 */
final readonly class SalarySummary
{
    /**
     * @param  array<int, int>  $rateCounts  upah per shift => jumlah shift dengan upah itu
     * @param  list<array{date: string, outlet: string, shift: string, sales: int, amount: int}>  $bonusLines
     */
    public function __construct(
        public Employee $employee,
        public int $shiftCount,
        public array $rateCounts,
        public array $bonusLines,
        public ?CarbonInterface $paidAt = null,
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

    public function total(): int
    {
        return $this->shiftPay() + $this->bonusTotal();
    }

    public function isPaid(): bool
    {
        return $this->paidAt !== null;
    }
}
