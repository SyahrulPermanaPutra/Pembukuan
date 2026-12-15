<?php

namespace App\Filament\Resources\BookkeepingEntries\Pages;

use App\Filament\Concerns\OutletDateScope;
use App\Filament\Resources\BookkeepingEntries\BookkeepingEntryResource;
use App\Models\BookkeepingEntry;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\EmbeddedTable;
use Filament\Schemas\Components\RenderHook;
use Filament\Schemas\Components\View;
use Filament\Schemas\Schema;
use Filament\View\PanelsRenderHook;
use Livewire\Attributes\Url;

/**
 * Daftar rekap per outlet & bulan/tanggal (bar outlet + dari/sampai + ‹ bulan ›) dengan ringkasan tinjauan.
 * Dua tampilan: 'hari' = total per tanggal (per outlet) seperti sheet REKAP ONLINE, untuk dicocokkan dengan
 * aplikasi GoFood/Grab/Shopee; klik satu tanggal -> tampilan 'shift' (tabel rekap per shift) tanggal itu.
 */
class ListBookkeepingEntries extends ListRecords
{
    use OutletDateScope;

    public const MODE_DAY = 'hari';

    public const MODE_SHIFT = 'shift';

    protected static string $resource = BookkeepingEntryResource::class;

    protected string $dateColumn = 'entry_date';

    #[Url(as: 'tampilan')]
    public string $mode = self::MODE_DAY;

    /** Periode & outlet tampilan per hari sebelum membuka satu tanggal, untuk tombol kembali. */
    public ?array $dayReturn = null;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make(),
        ];
    }

    public function setMode(string $mode): void
    {
        $this->mode = $mode === self::MODE_SHIFT ? self::MODE_SHIFT : self::MODE_DAY;
        if ($this->mode === self::MODE_DAY && $this->dayReturn) {
            ['outlet' => $this->outlet, 'month' => $this->month, 'from' => $this->dateFrom, 'to' => $this->dateTo] = $this->dayReturn;
            session(['panel_outlet_id' => $this->outlet]);
        }
        $this->dayReturn = null;
        $this->resetPage();
    }

    /** Dari tampilan per hari: buka rekap per shift satu tanggal (dan outlet) untuk dicek. */
    public function openDay(string $date, int $outletId): void
    {
        if (! array_key_exists($outletId, $this->outletOptions())) {
            return;
        }
        $this->dayReturn = ['outlet' => $this->outlet, 'month' => $this->month, 'from' => $this->dateFrom, 'to' => $this->dateTo];
        $this->outlet = (string) $outletId;
        session(['panel_outlet_id' => $this->outlet]);
        $this->dateFrom = $this->dateTo = $date;
        $this->mode = self::MODE_SHIFT;
        $this->resetPage();
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([
            View::make('filament.components.outlet-month-bar')->viewData(fn () => [
                'outlets' => $this->outletOptions(),
                ...$this->periodBar(),
                'stats' => $this->outletMonthStats(),
            ]),
            View::make('filament.components.bookkeeping-daily')->viewData(fn () => [
                'mode' => $this->mode,
                'canReturn' => $this->dayReturn !== null,
                'rows' => $this->mode === self::MODE_DAY ? $this->dailyRows() : [],
                'showOutlet' => $this->outlet === self::ALL_OUTLETS,
                'outletNames' => $this->outletOptions(),
            ]),
            $this->getTabsContentComponent()->hidden(fn () => $this->mode === self::MODE_DAY),
            RenderHook::make(PanelsRenderHook::RESOURCE_PAGES_LIST_RECORDS_TABLE_BEFORE)->hidden(fn () => $this->mode === self::MODE_DAY),
            EmbeddedTable::make()->hidden(fn () => $this->mode === self::MODE_DAY),
            RenderHook::make(PanelsRenderHook::RESOURCE_PAGES_LIST_RECORDS_TABLE_AFTER)->hidden(fn () => $this->mode === self::MODE_DAY),
        ]);
    }

    /**
     * Total rekap per tanggal + outlet pada periode terpilih (urut tanggal naik, seperti spreadsheet).
     *
     * @return list<object>
     */
    protected function dailyRows(): array
    {
        $query = $this->scopedQuery()->toBase()
            ->selectRaw('entry_date, outlet_id, COUNT(*) as shifts')
            ->selectRaw('SUM(CASE WHEN manager_reviewed_at IS NOT NULL THEN 1 ELSE 0 END) as reviewed')
            ->groupBy('entry_date', 'outlet_id')
            ->orderBy('entry_date')
            ->orderBy('outlet_id');
        foreach ([...BookkeepingEntry::MONEY_FIELDS, 'selisih'] as $field) {
            $query->selectRaw("COALESCE(SUM({$field}), 0) as {$field}");
        }

        return $query->get()->all();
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
