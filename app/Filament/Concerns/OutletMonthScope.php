<?php

namespace App\Filament\Concerns;

use App\Models\Outlet;
use App\Support\PanelLine;
use Carbon\CarbonImmutable;
use Filament\Schemas\Components\EmbeddedTable;
use Filament\Schemas\Components\RenderHook;
use Filament\Schemas\Components\View;
use Filament\Schemas\Schema;
use Filament\View\PanelsRenderHook;
use Illuminate\Database\Eloquent\Builder;
use Livewire\Attributes\Url;

/**
 * Halaman daftar (ListRecords) yang datanya dibatasi satu outlet + satu bulan, seperti laporan XenPOS:
 * bar "outlet ▾" + "‹ Bulan ›" di atas tabel, lalu kartu ringkasan (outletMonthStats()).
 * Bawaan: outlet pilihan terakhir (session, berlaku di semua halaman ini) atau outlet pertama lini aktif; bulan berjalan.
 * Halaman pemakai mengisi $dateColumn (kolom tanggal kerja) dan boleh mengisi outletMonthStats().
 */
trait OutletMonthScope
{
    public const ALL_OUTLETS = 'all';

    private const SESSION_KEY = 'panel_outlet_id';

    #[Url(as: 'outlet')]
    public ?string $outlet = null;

    #[Url(as: 'bulan')]
    public ?string $month = null;

    public function mountOutletMonthScope(): void
    {
        $options = $this->outletOptions();
        $wanted = $this->outlet ?? (string) session(self::SESSION_KEY, '');
        $this->outlet = $wanted === self::ALL_OUTLETS || array_key_exists((int) $wanted, $options)
            ? $wanted
            : (string) (array_key_first($options) ?? self::ALL_OUTLETS);

        $this->month = $this->validMonth($this->month)?->format('Y-m') ?? now()->format('Y-m');
    }

    public function updatedOutlet(): void
    {
        if ($this->outlet !== self::ALL_OUTLETS && ! array_key_exists((int) $this->outlet, $this->outletOptions())) {
            $this->outlet = self::ALL_OUTLETS;
        }
        session([self::SESSION_KEY => $this->outlet]);
        $this->resetPage();
    }

    public function shiftMonth(int $step): void
    {
        $next = $this->monthStart()->addMonths($step);
        if ($next->greaterThan(now()->startOfMonth())) {
            return;
        }
        $this->month = $next->format('Y-m');
        $this->resetPage();
    }

    /**
     * @return array<int, string> id => nama, outlet lini aktif
     */
    public function outletOptions(): array
    {
        return Outlet::query()->forLine(PanelLine::id())->orderBy('name')->pluck('name', 'id')->all();
    }

    public function monthStart(): CarbonImmutable
    {
        return $this->validMonth($this->month) ?? CarbonImmutable::now()->startOfMonth();
    }

    public function outletLabel(): string
    {
        return $this->outlet === self::ALL_OUTLETS ? 'Semua outlet' : ($this->outletOptions()[(int) $this->outlet] ?? 'Semua outlet');
    }

    /**
     * Rentang tanggal yang ditampilkan; bawaan sebulan penuh.
     *
     * @return array{0: CarbonImmutable, 1: CarbonImmutable}
     */
    protected function period(): array
    {
        return [$this->monthStart(), $this->monthStart()->endOfMonth()];
    }

    /** Data bar periode untuk view; halaman boleh menambah pemilihan tanggal ('pickDates'). */
    protected function periodBar(): array
    {
        return [
            'periodLabel' => $this->monthStart()->translatedFormat('F Y'),
            'canGoNext' => $this->monthStart()->lessThan(now()->startOfMonth()),
        ];
    }

    /**
     * Kartu ringkasan untuk outlet & bulan terpilih.
     *
     * @return list<array{label: string, value: string, color?: string}>
     */
    protected function outletMonthStats(): array
    {
        return [];
    }

    /**
     * Query dasar halaman (lini aktif) dibatasi outlet & periode terpilih. Juga dipakai kartu ringkasan.
     */
    protected function scopedQuery(): Builder
    {
        [$start, $end] = $this->period();

        return static::getResource()::getEloquentQuery()
            ->when($this->outlet !== self::ALL_OUTLETS, fn (Builder $q) => $this->whereOutlet($q, (int) $this->outlet))
            // Batas atas = sebelum hari berikutnya, supaya kolom tanggal+jam di hari terakhir ikut terhitung.
            ->where($this->dateColumn, '>=', $start->toDateString())
            ->where($this->dateColumn, '<', $end->addDay()->toDateString());
    }

    /** Batasi ke satu outlet; ditimpa halaman yang datanya punya lebih dari satu kolom outlet. */
    protected function whereOutlet(Builder $query, int $outletId): Builder
    {
        return $query->where($query->qualifyColumn('outlet_id'), $outletId);
    }

    protected function getTableQuery(): Builder
    {
        return $this->scopedQuery();
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([
            View::make('filament.components.outlet-month-bar')->viewData(fn () => [
                'outlets' => $this->outletOptions(),
                ...$this->periodBar(),
                'stats' => $this->outletMonthStats(),
            ]),
            $this->getTabsContentComponent(),
            RenderHook::make(PanelsRenderHook::RESOURCE_PAGES_LIST_RECORDS_TABLE_BEFORE),
            EmbeddedTable::make(),
            RenderHook::make(PanelsRenderHook::RESOURCE_PAGES_LIST_RECORDS_TABLE_AFTER),
        ]);
    }

    private function validMonth(?string $month): ?CarbonImmutable
    {
        if (! $month || ! preg_match('/^\d{4}-\d{2}$/', $month)) {
            return null;
        }
        $date = CarbonImmutable::createFromFormat('!Y-m', $month);

        return $date && $date->lessThanOrEqualTo(now()->startOfMonth()) ? $date : null;
    }
}
