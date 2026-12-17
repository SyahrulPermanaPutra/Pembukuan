<?php

namespace App\Filament\Widgets;

use App\Enums\StockTransferStatus;
use App\Filament\Resources\StockCounts\StockCountResource;
use App\Filament\Resources\StockEdits\StockEditResource;
use App\Filament\Resources\StockLevels\StockLevelResource;
use App\Filament\Resources\StockTransfers\StockTransferResource;
use App\Models\Outlet;
use App\Models\StockCount;
use App\Models\StockCountItem;
use App\Models\StockTransfer;
use App\Services\Stok\CountSchedule;
use App\Support\IndonesianCalendar;
use App\Support\PanelAccess;
use App\Support\PanelLine;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;

/**
 * Peringatan stok di dashboard: stok menipis, opname mingguan, transfer menggantung, selisih opname, edit stok PIC.
 */
class StockOverview extends StatsOverviewWidget
{
    /** Bisa dibatasi admin per akun manajer (Akun Login -> Akses halaman). */
    public static function canView(): bool
    {
        return PanelAccess::canOpen(static::class);
    }

    protected static ?int $sort = 2;

    protected ?string $heading = 'Stok';

    protected function getStats(): array
    {
        $low = StockLevelResource::lowQuery()->with(['item:id,name', 'outlet:id,name,code'])->get();
        $lowExamples = $low->take(3)->map(fn ($l) => "{$l->item->name} ({$l->outlet->shortName()})")->implode(', ');

        $countDate = app(CountSchedule::class)->lastCountDay();
        $outlets = Outlet::active()->forLine(PanelLine::id())->ordered()->get(['id', 'name']);
        // Opname minggu ini = sejak hari opname terakhir (termasuk susulan).
        $countIds = StockCount::whereIn('outlet_id', PanelLine::outletIds())->where('count_date', '>=', $countDate->toDateString())->orderBy('id')->pluck('id', 'outlet_id');
        $notCounted = $outlets->reject(fn (Outlet $o) => $countIds->has($o->id));

        $openTransfers = StockTransfer::whereIn('from_outlet_id', PanelLine::outletIds())->where('status', StockTransferStatus::Sent);
        $openCount = (clone $openTransfers)->count();
        $staleCount = (clone $openTransfers)->where('sent_at', '<', now()->subDay())->count();

        $missingItems = StockCountItem::whereIn('stock_count_id', $countIds->values())->where('difference', '<', 0)->count();

        $stats = [
            Stat::make('Stok menipis', (string) $low->count())
                ->description($lowExamples ?: 'Semua stok di atas minimum')
                ->color($low->isEmpty() ? 'success' : 'danger')
                ->url(StockLevelResource::getUrl('index')),
            Stat::make('Opname '.IndonesianCalendar::dayName($countDate->dayOfWeekIso).' '.$countDate->translatedFormat('d M'), ($outlets->count() - $notCounted->count()).' / '.$outlets->count().' outlet')
                ->description($notCounted->isEmpty() ? 'Semua outlet sudah opname' : 'Belum: '.$notCounted->map(fn (Outlet $o) => $o->shortName())->implode(', '))
                ->color($notCounted->isEmpty() ? 'success' : 'warning')
                ->url(StockCountResource::getUrl('index')),
            Stat::make('Barang fisik kurang (opname terakhir)', (string) $missingItems)
                ->description($missingItems ? 'Lihat rincian selisih di Hasil Opname' : 'Tidak ada selisih minus')
                ->color($missingItems ? 'danger' : 'success')
                ->url(StockCountResource::getUrl('index')),
            Stat::make('Transfer belum diterima', (string) $openCount)
                ->description($staleCount ? "{$staleCount} lebih dari 24 jam" : 'Tidak ada yang menggantung')
                ->color($staleCount ? 'danger' : ($openCount ? 'warning' : 'success'))
                ->url(StockTransferResource::getUrl('index')),
        ];
        // Edit Stok PIC hanya ada di lini tanpa stasiun (Degan).
        if (! StockEditResource::canAccess()) {
            return $stats;
        }
        $edits = StockEditResource::notReviewedQuery()->count();

        return [
            ...$stats,
            Stat::make('Edit stok PIC belum ditinjau', (string) $edits)
                ->description($edits ? 'Stok diubah PIC, cek alasannya' : 'Tidak ada edit baru')
                ->color($edits ? 'danger' : 'success')
                ->url(StockEditResource::getUrl('index')),
        ];
    }
}
