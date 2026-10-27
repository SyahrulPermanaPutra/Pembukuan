<?php

namespace Database\Factories;

use App\Enums\ShiftFillMode;
use App\Enums\StandardShift;
use App\Models\Outlet;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Outlet>
 */
class OutletFactory extends Factory
{
    public function definition(): array
    {
        $name = fake()->unique()->city();

        return [
            'name' => "Outlet {$name}",
            'code' => str($name)->slug()->value(),
            'is_active' => true,
            'sort_order' => 0,
        ];
    }

    /**
     * Outlet dengan shift standar pagi & sore (opsional middle otomatis).
     */
    public function withShifts(int $capacity = 2, bool $middle = false): static
    {
        return $this->afterCreating(function (Outlet $outlet) use ($capacity, $middle) {
            $shifts = $middle ? [StandardShift::Pagi, StandardShift::Middle, StandardShift::Sore] : [StandardShift::Pagi, StandardShift::Sore];
            foreach ($shifts as $i => $shift) {
                $outlet->shifts()->create([
                    'name' => $shift->value,
                    'label' => $shift->label(),
                    'start_time' => $shift->defaultStart(),
                    'end_time' => $shift->defaultEnd(),
                    'capacity' => $shift === StandardShift::Middle ? 1 : $capacity,
                    'fill_mode' => $shift === StandardShift::Middle ? ShiftFillMode::AutoFlex : ShiftFillMode::Request,
                    'requires_recap' => $shift !== StandardShift::Middle,
                    'sort_order' => $i,
                ]);
            }
        });
    }

    public function at(float $latitude, float $longitude, ?int $radius = null): static
    {
        return $this->state(fn () => ['latitude' => $latitude, 'longitude' => $longitude, 'geofence_radius_m' => $radius]);
    }
}
