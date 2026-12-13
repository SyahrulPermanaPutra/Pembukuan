<?php

namespace App\Filament\Clusters;

use App\Filament\Concerns\KeepsPageUrls;
use BackedEnum;
use Filament\Clusters\Cluster;
use Filament\Pages\Enums\SubNavigationPosition;
use Filament\Support\Icons\Heroicon;
use UnitEnum;

/**
 * Menu "Rekap Gaji": tab Rekap, Bonus Omset, dan Potongan Telat. Izin manajer tetap per tab.
 * Bonus & Potongan Lain sengaja menu sendiri: itu catatan per orang, bukan aturan.
 */
class PayrollCluster extends Cluster
{
    use KeepsPageUrls;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedCalculator;

    protected static string|UnitEnum|null $navigationGroup = 'Penggajian';

    protected static ?int $navigationSort = 1;

    protected static ?string $navigationLabel = 'Rekap Gaji';

    protected static ?string $clusterBreadcrumb = 'Rekap Gaji';

    protected static ?string $slug = 'gaji';

    protected static ?SubNavigationPosition $subNavigationPosition = SubNavigationPosition::Top;
}
