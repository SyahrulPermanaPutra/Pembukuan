<?php

namespace App\Filament\Pages;

use App\Models\BusinessLine;
use App\Support\PanelLine;
use Filament\Pages\Dashboard;
use Filament\Pages\Page;
use Filament\Support\Enums\Width;

/**
 * Pilih lini bisnis setelah login (middleware EnsurePanelLine mengarahkan ke sini): halaman penuh tanpa sidebar
 * (layout simple Filament, seperti halaman login): satu kartu kecil berisi dropdown lini + tombol Masuk (meniru pilih bisnis XenPOS).
 * Semua data panel lalu disaring ke lini itu.
 * Ganti lini lewat dropdown lini di topbar (POST panel-line.switch) atau buka halaman ini lagi.
 */
class SelectBusinessLine extends Page
{
    protected string $view = 'filament.pages.select-business-line';

    protected static string $layout = 'filament-panels::components.layout.simple';

    protected static ?string $slug = 'pilih-lini';

    protected static ?string $title = 'Pilih lini bisnis';

    protected ?string $subheading = 'Dashboard dan semua data panel akan terfokus ke lini yang kamu pilih.';

    public ?int $lineId = null;

    protected static bool $shouldRegisterNavigation = false;

    public function hasLogo(): bool
    {
        return true;
    }

    protected function getLayoutData(): array
    {
        return ['hasTopbar' => true, 'maxContentWidth' => Width::Medium];
    }

    public function mount(): void
    {
        $this->lineId = PanelLine::hasSelection() ? PanelLine::id() : array_key_first(PanelLine::options());
    }

    protected function getViewData(): array
    {
        return [
            'lines' => BusinessLine::query()->whereKey(array_keys(PanelLine::options()))->ordered()->pluck('name', 'id'),
        ];
    }

    public function submit(): void
    {
        $this->validate(['lineId' => ['required', 'integer']], ['lineId.required' => 'Pilih lini bisnis dulu.']);
        $this->choose($this->lineId);
    }

    public function choose(int $lineId): void
    {
        PanelLine::set($lineId);
        $this->redirect(Dashboard::getUrl());
    }
}
