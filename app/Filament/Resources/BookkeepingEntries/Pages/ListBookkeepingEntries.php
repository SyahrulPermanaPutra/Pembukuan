<?php

namespace App\Filament\Resources\BookkeepingEntries\Pages;

use App\Filament\Concerns\OutletMonthScope;
use App\Filament\Resources\BookkeepingEntries\BookkeepingEntryResource;
use Carbon\CarbonImmutable;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;
use Livewire\Attributes\Url;

/**
 * Daftar rekap per outlet & bulan (bar outlet + ‹ bulan ›) dengan ringkasan tinjauan.
 * Tanggal dari/sampai (opsional) menggantikan bulan: satu hari atau rentang bebas, dan ‹ › bergeser sepanjang rentang itu.
 */
class ListBookkeepingEntries extends ListRecords
{
    use OutletMonthScope {
        shiftMonth as private shiftWholeMonth;
        period as private monthPeriod;
        periodBar as private monthBar;
    }

    protected static string $resource = BookkeepingEntryResource::class;

    protected string $dateColumn = 'entry_date';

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

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make(),
        ];
    }

    protected function outletMonthStats(): array
    {
        $totals = $this->scopedQuery()->toBase()
            ->selectRaw('COALESCE(SUM(transaksi), 0) as transaksi, COALESCE(SUM(selisih), 0) as selisih')
            ->selectRaw('SUM(CASE WHEN manager_reviewed_at IS NULL THEN 1 ELSE 0 END) as unreviewed')
            ->selectRaw('SUM(CASE WHEN is_flagged = 1 AND manager_reviewed_at IS NOT NULL THEN 1 ELSE 0 END) as awaiting')
            ->first();
        $rp = fn (int $v) => ($v < 0 ? '-' : '').'Rp'.number_format(abs($v), 0, ',', '.');

        return [
            ['label' => 'Total transaksi', 'value' => $rp((int) $totals->transaksi)],
            ['label' => 'Total selisih', 'value' => $rp((int) $totals->selisih), 'color' => (int) $totals->selisih === 0 ? 'success' : 'danger'],
            ['label' => 'Belum ditinjau manajer', 'value' => (string) (int) $totals->unreviewed, 'color' => $totals->unreviewed ? 'warning' : 'success'],
            ['label' => 'Menunggu disetujui owner', 'value' => (string) (int) $totals->awaiting, 'color' => $totals->awaiting ? 'warning' : 'success'],
        ];
    }
}
