<?php

namespace App\Filament\Resources\StockTransfers\Pages;

use App\Enums\StockTransferStatus;
use App\Filament\Concerns\OutletDateScope;
use App\Filament\Resources\StockTransfers\StockTransferResource;
use Filament\Resources\Pages\ListRecords;
use Illuminate\Database\Eloquent\Builder;

/**
 * Transfer per outlet & bulan/tanggal kirim.
 */
class ListStockTransfers extends ListRecords
{
    use OutletDateScope;

    protected static string $resource = StockTransferResource::class;

    protected string $dateColumn = 'sent_at';

    public function mount(): void
    {
        $this->openPending(StockTransferResource::getEloquentQuery()->where('status', StockTransferStatus::Sent));
        parent::mount();
    }

    /** Transfer tampil di outlet pengirim maupun penerima. */
    protected function whereOutlet(Builder $query, int $outletId): Builder
    {
        return $query->where(fn (Builder $q) => $q->where('from_outlet_id', $outletId)->orWhere('to_outlet_id', $outletId));
    }
}
