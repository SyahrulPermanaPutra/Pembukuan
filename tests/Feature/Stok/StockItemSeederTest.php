<?php

namespace Tests\Feature\Stok;

use App\Models\Outlet;
use App\Models\StockItem;
use App\Models\StockLevel;
use Database\Seeders\StockItemSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class StockItemSeederTest extends TestCase
{
    use RefreshDatabase;

    public function test_seeds_items_with_minimum_stock_for_every_outlet(): void
    {
        Outlet::factory()->count(2)->create();

        $this->seed(StockItemSeeder::class);

        $this->assertSame(24, StockItem::count());
        $cup = StockItem::firstWhere('name', 'Cup');
        $this->assertSame(500.0, $cup->default_min_quantity);
        $this->assertSame(2, $cup->levels()->count());
        $this->assertEquals(500, $cup->levels()->first()->min_quantity);
        $this->assertSame(0, StockLevel::where('quantity', '>', 0)->count());
    }

    public function test_rerun_keeps_admin_changes(): void
    {
        $this->seed(StockItemSeeder::class);
        StockItem::firstWhere('name', 'Gula')->update(['unit' => 'bungkus', 'default_min_quantity' => 10]);

        $this->seed(StockItemSeeder::class);

        $this->assertSame(24, StockItem::count());
        $gula = StockItem::firstWhere('name', 'Gula');
        $this->assertSame('bungkus', $gula->unit);
        $this->assertSame(10.0, $gula->default_min_quantity);
    }
}
