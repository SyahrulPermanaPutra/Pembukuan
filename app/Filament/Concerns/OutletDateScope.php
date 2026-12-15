<?php

namespace App\Filament\Concerns;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Livewire\Attributes\Url;

/**
 * OutletMonthScope + tanggal dari/sampai (opsional) yang menggantikan bulan: satu hari atau rentang bebas,
 * dan ‹ › bergeser sepanjang rentang itu. Dipakai Pembukuan dan daftar stok.
 */
trait OutletDateScope
{
    use OutletMonthScope {
        shiftMonth as private shiftWholeMonth;
        period as private monthPeriod;
        periodBar as private monthBar;
    }

    #[Url(as: 'dari')]
    public ?string $dateFrom = null;

    #[Url(as: 'sampai')]
    public ?string $dateTo = null;

    public function updatedDateFrom(): void
    {
        $from = $this->pastDate($this->dateFrom);
        $to = $this->pastDate($this->dateTo);
        $this->setRange($from, $from && $to ? $from->max($to) : $from);
    }

    public function updatedDateTo(): void
    {
        $from = $this->pastDate($this->dateFrom);
        $to = $this->pastDate($this->dateTo);
        $this->setRange($from && $to ? $from->min($to) : $to, $to);
    }

    /** Kembali ke tampilan sebulan penuh, di bulan rentang yang sedang dilihat. */
    public function clearDates(): void
    {
        $this->month = $this->period()[0]->format('Y-m');
        $this->setRange(null, null);
    }

    public function shiftMonth(int $step): void
    {
        if (! $this->range()) {
            $this->shiftWholeMonth($step);

            return;
        }
        [$from, $to] = $this->range();
        $days = ((int) $from->diffInDays($to) + 1) * $step;
        if ($from->addDays($days)->greaterThan(today())) {
            return;
        }
        $this->dateFrom = $from->addDays($days)->toDateString();
        $this->dateTo = $to->addDays($days)->toDateString();
        $this->resetPage();
    }

    protected function period(): array
    {
        return $this->range() ?? $this->monthPeriod();
    }

    protected function periodBar(): array
    {
        $range = $this->range();
        if (! $range) {
            return [...$this->monthBar(), 'pickDates' => true];
        }
        [$from, $to] = $range;

        return [
            'periodLabel' => $from->equalTo($to)
                ? $from->translatedFormat('l, j M Y')
                : $from->translatedFormat($from->isSameYear($to) ? 'j M' : 'j M Y').' – '.$to->translatedFormat('j M Y'),
            'canGoNext' => $to->lessThan(today()),
            'pickDates' => true,
            'hasRange' => true,
        ];
    }

    /** @return array{0: CarbonImmutable, 1: CarbonImmutable}|null null = tampilkan sebulan penuh */
    private function range(): ?array
    {
        $from = $this->parseDate($this->dateFrom);
        $to = $this->parseDate($this->dateTo);

        return $from && $to && $from->lessThanOrEqualTo($to) ? [$from, $to] : null;
    }

    private function setRange(?CarbonImmutable $from, ?CarbonImmutable $to): void
    {
        $this->dateFrom = $from?->toDateString();
        $this->dateTo = $to?->toDateString();
        $this->resetPage();
    }

    /** Tanggal pilihan user, paling jauh hari ini. */
    private function pastDate(?string $date): ?CarbonImmutable
    {
        return $this->parseDate($date)?->min(today());
    }

    private function parseDate(?string $date): ?CarbonImmutable
    {
        return $date && CarbonImmutable::hasFormat($date, 'Y-m-d') ? CarbonImmutable::createFromFormat('!Y-m-d', $date) : null;
    }

    /**
     * Bila masih ada data yang menunggu ditindak, buka langsung semua outlet sejak yang tertua supaya tidak
     * tersembunyi di outlet/bulan lain. Dipanggil dari mount() halaman; pilihan di URL tetap menang.
     */
    protected function openPending(Builder $pending): void
    {
        if ($this->outlet !== null || $this->month !== null || $this->dateFrom !== null || $this->dateTo !== null) {
            return;
        }
        $oldest = $pending->min($this->dateColumn);
        if (! $oldest) {
            return;
        }
        $this->outlet = self::ALL_OUTLETS;
        $oldest = CarbonImmutable::parse($oldest);
        if ($oldest->lessThan(now()->startOfMonth())) {
            $this->dateFrom = $oldest->toDateString();
            $this->dateTo = today()->toDateString();
        }
    }
}
