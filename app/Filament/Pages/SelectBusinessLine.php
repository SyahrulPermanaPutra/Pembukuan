<?php

namespace App\Filament\Pages;

use App\Models\BusinessLine;
use App\Support\PanelLine;
use Filament\Pages\Dashboard;
use Filament\Pages\Page;
use Filament\Support\Enums\Width;

/**
 * Pilih lini bisnis setelah login (middleware EnsurePanelLine mengarahkan ke sini): halaman penuh tanpa sidebar
 * (layout simple Filament, seperti halaman login), satu kartu per lini. Semua data panel lalu disaring ke lini itu.
 * Ganti lini lewat dropdown lini di topbar (POST panel-line.switch) atau buka halaman ini lagi.
 */
class SelectBusinessLine extends Page
{
    protected string $view = 'filament.pages.select-business-line';

    protected static string $layout = 'filament-panels::components.layout.simple';

    protected static ?string $slug = 'pilih-lini';

    protected static ?string $title = 'Pilih lini bisnis';

    protected ?string $subheading = 'Dashboard dan semua data panel akan terfokus ke lini yang kamu pilih.';

    protected static bool $shouldRegisterNavigation = false;

    public function hasLogo(): bool
    {
        return true;
    }

    protected function getLayoutData(): array
    {
        return ['hasTopbar' => true, 'maxContentWidth' => Width::FourExtraLarge];
    }

    protected function getViewData(): array
    {
        return [
            'lines' => BusinessLine::query()
                ->whereKey(array_keys(PanelLine::options()))
                ->ordered()
                ->withCount([
                    'outlets' => fn ($q) => $q->active(),
                    'employees' => fn ($q) => $q->active(),
                ])
                ->get(),
            'currentId' => PanelLine::hasSelection() ? PanelLine::id() : null,
        ];
    }

    public function choose(int $lineId): void
    {
        PanelLine::set($lineId);
        $this->redirect(Dashboard::getUrl());
    }
}
