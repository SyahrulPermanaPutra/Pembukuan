<?php

namespace Database\Factories;

use App\Models\StockItem;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<StockItem>
 */
class StockItemFactory extends Factory
{
    public function definition(): array
    {
        return [
            'name' => ucfirst(fake()->unique()->words(2, true)),
            'unit' => fake()->randomElement(['pcs', 'kg', 'liter', 'pack']),
            'stock_category_id' => null,
            'default_min_quantity' => 0,
            'is_active' => true,
            'sort_order' => 0,
        ];
    }

    public function minimum(float $quantity): static
    {
        return $this->state(fn () => ['default_min_quantity' => $quantity]);
    }
}
