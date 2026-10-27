<?php

namespace Database\Factories;

use App\Models\BonusTier;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<BonusTier>
 */
class BonusTierFactory extends Factory
{
    public function definition(): array
    {
        return [
            'outlet_id' => null,
            'min_sales' => 2_000_000,
            'amount' => 10_000,
            'is_active' => true,
        ];
    }
}
