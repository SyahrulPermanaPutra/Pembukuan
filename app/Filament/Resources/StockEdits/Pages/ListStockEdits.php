<?php

namespace App\Filament\Resources\StockEdits\Pages;

use App\Filament\Concerns\OutletDateScope;
use App\Filament\Resources\StockEdits\StockEditResource;
use Filament\Resources\Pages\ListRecords;

/**
 * Edit stok PIC per outlet & bulan/tanggal.
 */
class ListStockEdits extends ListRecords
{
    use OutletDateScope;

    protected static string $resource = StockEditResource::class;

    protected string $dateColumn = 'created_at';

    public function mount(): void
    {
        $this->openPending(StockEditResource::notReviewedQuery());
        parent::mount();
    }
}
