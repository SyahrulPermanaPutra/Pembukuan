<?php

namespace App\Filament\Resources\StockMovements\Pages;

use App\Filament\Concerns\OutletDateScope;
use App\Filament\Resources\StockMovements\StockMovementResource;
use Filament\Resources\Pages\ListRecords;

/**
 * Buku stok per outlet & bulan/tanggal.
 */
class ListStockMovements extends ListRecords
{
    use OutletDateScope;

    protected static string $resource = StockMovementResource::class;

    protected string $dateColumn = 'movement_date';
}
