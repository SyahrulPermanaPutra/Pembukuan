<?php

namespace Database\Factories;

use App\Models\Employee;
use App\Models\Outlet;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Employee>
 */
class EmployeeFactory extends Factory
{
    public function definition(): array
    {
        return [
            'code' => strtoupper(fake()->unique()->lexify('???')).fake()->unique()->numberBetween(1, 999),
            'name' => fake()->firstName(),
            'pin' => '482913',
            'is_active' => true,
            'is_fulltime' => false,
        ];
    }

    public function fulltimeAt(Outlet $outlet): static
    {
        return $this->state(fn () => ['is_fulltime' => true, 'outlet_id' => $outlet->id, 'team_outlet_id' => $outlet->id]);
    }

    public function inTeam(Outlet $outlet, ?Outlet $secondary = null): static
    {
        return $this->state(fn () => ['team_outlet_id' => $outlet->id, 'secondary_outlet_id' => $secondary?->id]);
    }

    public function backup(): static
    {
        return $this->state(fn () => ['is_backup' => true]);
    }

    public function pic(): static
    {
        return $this->state(fn () => ['is_pic' => true]);
    }

    /**
     * Penanggung jawab stok di outlet tertentu.
     */
    public function stockKeeperAt(Outlet ...$outlets): static
    {
        return $this->afterCreating(fn (Employee $employee) => $employee->stockOutlets()->attach(collect($outlets)->pluck('id')));
    }

    public function inactive(): static
    {
        return $this->state(fn () => ['is_active' => false]);
    }
}
