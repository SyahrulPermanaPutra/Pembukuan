<?php

namespace App\Filament\Pages;

use App\Models\Outlet;
use App\Services\Stok\ShoppingList;
use BackedEnum;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use UnitEnum;

/**
 * Rekomendasi belanja Senin per outlet (lihat ShoppingList). Hanya baca; manajer juga bisa melihat.
 */
class ShoppingListPage extends Page
{
    protected string $view = 'filament.pages.shopping-list';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedShoppingCart;

    protected static string|UnitEnum|null $navigationGroup = 'Stok';

    protected static ?int $navigationSort = 6;

    protected static ?string $navigationLabel = 'Belanja Senin';

    protected static ?string $title = 'Rekomendasi Belanja Senin';

    protected static ?string $slug = 'belanja-senin';

    public ?int $outletId = null;

    public function mount(): void
    {
        $this->outletId = Outlet::active()->ordered()->value('id');
    }

    protected function getViewData(): array
    {
        $outlet = $this->outletId ? Outlet::active()->find($this->outletId) : null;

        return [
            'outlets' => Outlet::active()->ordered()->pluck('name', 'id'),
            'outlet' => $outlet,
            'list' => $outlet ? app(ShoppingList::class)->forOutlet($outlet) : null,
        ];
    }
}
