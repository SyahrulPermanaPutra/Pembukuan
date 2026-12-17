<?php

namespace App\Filament\Widgets;

use App\Exceptions\PosUnavailableException;
use App\Filament\Pages\PosShiftRepair;
use App\Services\Kasir\PosOpenShifts;
use App\Support\PanelAccess;
use Filament\Widgets\Widget;

/**
 * Dashboard owner: peringatan bila ada shift POS XenPOS yang tertinggal terbuka (31 hari terakhir, semua outlet
 * akun POS), dengan tautan ke halaman Shift POS Terbuka. Dimuat lazy; angka dari cache dan diperbarui di latar
 * (PosOpenShifts::counts), jadi dashboard tidak menunggu POS. Tombol Cek ulang = cek langsung ke POS.
 * Tidak masuk daftar widget manajer (PanelAccess::WIDGETS) karena khusus owner.
 */
class PosOpenShiftsAlert extends Widget
{
    protected string $view = 'filament.widgets.pos-open-shifts-alert';

    protected static ?int $sort = 0;

    protected int|string|array $columnSpan = 'full';

    public static function canView(): bool
    {
        return PanelAccess::isOwner() && PosOpenShifts::isEnabled();
    }

    public function refresh(PosOpenShifts $service): void
    {
        $service->counts(fresh: true);
    }

    protected function getViewData(): array
    {
        $service = app(PosOpenShifts::class);
        try {
            $counts = $service->counts();
            $outlets = $service->outlets();
        } catch (PosUnavailableException $e) {
            return ['error' => $e->getMessage(), 'items' => [], 'total' => 0];
        }

        $items = collect($counts)->map(fn (int $n, int $id) => [
            'name' => $outlets[$id] ?? "Outlet POS #{$id}",
            'count' => $n,
            'url' => PosShiftRepair::getUrl(['outlet' => $id]),
        ])->sortByDesc('count')->values()->all();

        return ['error' => null, 'items' => $items, 'total' => array_sum($counts)];
    }
}
