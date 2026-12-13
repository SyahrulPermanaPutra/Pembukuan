<?php

namespace App\Filament\Clusters;

use App\Filament\Concerns\KeepsPageUrls;
use BackedEnum;
use Filament\Clusters\Cluster;
use Filament\Pages\Enums\SubNavigationPosition;
use Filament\Support\Icons\Heroicon;
use UnitEnum;

/**
 * Menu "Audit Log": tab Aktivitas (audit_logs) dan Login (login_logs). Izin manajer tetap per tab.
 */
class LogCluster extends Cluster
{
    use KeepsPageUrls;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedClipboardDocumentList;

    protected static string|UnitEnum|null $navigationGroup = 'Keamanan';

    protected static ?string $navigationLabel = 'Audit Log';

    protected static ?string $clusterBreadcrumb = 'Audit Log';

    protected static ?string $slug = 'log';

    protected static ?SubNavigationPosition $subNavigationPosition = SubNavigationPosition::Top;
}
