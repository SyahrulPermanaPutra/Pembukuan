<?php

namespace App\Filament\Resources\StationUsages\Pages;

use App\Filament\Concerns\OutletDateScope;
use App\Filament\Resources\StationUsages\StationUsageResource;
use Filament\Resources\Pages\ListRecords;
use Illuminate\Database\Eloquent\Builder;

/**
 * Pemakaian stasiun per outlet & bulan/tanggal hitung sisa.
 */
class ListStationUsages extends ListRecords
{
    use OutletDateScope;

    protected static string $resource = StationUsageResource::class;

    protected string $dateColumn = 'station_counts.count_date';

    protected function whereOutlet(Builder $query, int $outletId): Builder
    {
        return $query->where('station_counts.outlet_id', $outletId);
    }
}
