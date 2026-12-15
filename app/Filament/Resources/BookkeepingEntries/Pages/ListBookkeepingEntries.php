<?php

namespace App\Filament\Resources\BookkeepingEntries\Pages;

use App\Filament\Concerns\OutletDateScope;
use App\Filament\Resources\BookkeepingEntries\BookkeepingEntryResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

/**
 * Daftar rekap per outlet & bulan/tanggal (bar outlet + dari/sampai + ‹ bulan ›) dengan ringkasan tinjauan.
 */
class ListBookkeepingEntries extends ListRecords
{
    use OutletDateScope;

    protected static string $resource = BookkeepingEntryResource::class;

    protected string $dateColumn = 'entry_date';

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
