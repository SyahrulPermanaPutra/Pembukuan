<?php

namespace App\Filament\Pages;

use App\Support\PanelLine;
use Filament\Pages\Dashboard;
use Filament\Pages\Page;

/**
 * Pilih lini bisnis setelah login (middleware EnsurePanelLine mengarahkan ke sini). Semua data panel
 * lalu disaring ke lini itu. Dibuka lagi dari tombol lini di topbar untuk ganti lini.
 */
class SelectBusinessLine extends Page
{
    protected string $view = 'filament.pages.select-business-line';

    protected static ?string $slug = 'pilih-lini';

    protected static ?string $title = 'Pilih lini bisnis';

    protected static bool $shouldRegisterNavigation = false;

    protected function getViewData(): array
    {
        return [
            'lines' => PanelLine::options(),
            'currentId' => PanelLine::hasSelection() ? PanelLine::id() : null,
        ];
    }

    public function choose(int $lineId): void
    {
        PanelLine::set($lineId);
        $this->redirect(Dashboard::getUrl());
    }
}
