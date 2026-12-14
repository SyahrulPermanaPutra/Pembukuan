<?php

namespace App\Support;

use App\Filament\Concerns\ManagerPageAccess;
use App\Filament\Widgets\LeaveQueue;
use App\Filament\Widgets\OverviewStats;
use App\Filament\Widgets\ShiftRequestSummary;
use App\Filament\Widgets\StockOverview;
use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\Auth;
use UnitEnum;

/**
 * Hak akses panel admin. Manajer bisa mengubah data seperti owner, sebatas halaman yang dicentang admin
 * di Akun Login (canOpen). Pengecualian isOwner(): pembukuan (manajer hanya krosscek), akun login,
 * dan pengaturan gaji yang berlaku ke semua lini (upah per shift, potongan telat, bonus "Semua outlet").
 */
final class PanelAccess
{
    /** Widget dashboard yang bisa diatur per manajer (widget tidak punya label navigasi). */
    private const WIDGETS = [
        OverviewStats::class => 'Ringkasan hari ini',
        LeaveQueue::class => 'Antrean request libur',
        ShiftRequestSummary::class => 'Rekap request shift',
        StockOverview::class => 'Ringkasan stok',
    ];

    public static function canWrite(): bool
    {
        $user = Auth::guard('web')->user();

        return $user instanceof User && $user->canViewPanel();
    }

    /**
     * Khusus admin / owner: mengubah pembukuan, akun login, dan pengaturan gaji semua lini.
     */
    public static function isOwner(): bool
    {
        $user = Auth::guard('web')->user();

        return $user instanceof User && $user->isAdmin();
    }

    public static function isReadOnly(): bool
    {
        return ! self::canWrite();
    }

    /**
     * Boleh membuka halaman / resource / widget panel ini? (menu, URL langsung, dan pencarian ikut aturan ini)
     */
    public static function canOpen(string $class): bool
    {
        $user = Auth::guard('web')->user();

        return $user instanceof User && $user->canOpenPanelPage($class);
    }

    /**
     * Pilihan halaman untuk form Akun Login, dikelompokkan per grup menu.
     *
     * @return array<string, array<class-string, string>> grup => [class => label]
     */
    public static function pageOptions(): array
    {
        $panel = Filament::getPanel('admin');
        $groups = ['Dashboard' => self::WIDGETS];

        $items = collect([...$panel->getResources(), ...$panel->getPages()])
            // Hanya yang bisa dibatasi (Dashboard, Pilih lini, dan halaman khusus admin tidak ikut).
            ->filter(fn (string $class) => in_array(ManagerPageAccess::class, class_uses_recursive($class), true))
            ->sortBy(fn (string $class) => $class::getNavigationSort() ?? 0);

        foreach ($items as $class) {
            // Halaman yang digabung jadi tab: ikut grup menu induknya, dicentang per tab.
            $cluster = $class::getCluster();
            $group = ($cluster ?? $class)::getNavigationGroup();
            $group = $group instanceof UnitEnum ? $group->name : ($group ?? 'Lainnya');
            $groups[$group][$class] = ($cluster ? $cluster::getNavigationLabel().' → ' : '').$class::getNavigationLabel();
        }

        // Urutan grup mengikuti menu panel.
        $order = collect($panel->getNavigationGroups())->map(fn ($g) => $g->getLabel())->values()->all();

        return collect($groups)->sortBy(fn ($v, string $group) => $group === 'Dashboard' ? -1 : (array_search($group, $order, true) === false ? 99 : array_search($group, $order, true)))->all();
    }
}
