<?php

namespace App\Filament\Resources\StockLosses\Pages;

use App\Filament\Concerns\OutletDateScope;
use App\Filament\Resources\StockLosses\StockLossResource;
use Filament\Resources\Pages\ListRecords;

/**
 * Laporan rusak & terbuang per outlet & bulan/tanggal.
 */
class ListStockLosses extends ListRecords
{
    use OutletDateScope;

    protected static string $resource = StockLossResource::class;

    protected string $dateColumn = 'loss_date';
}
