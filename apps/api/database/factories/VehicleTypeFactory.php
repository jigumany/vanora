<?php

namespace Database\Factories;

use App\Models\VehicleType;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<VehicleType> */
class VehicleTypeFactory extends Factory
{
    protected $model = VehicleType::class;

    /** @return array<string, mixed> */
    public function definition(): array
    {
        return ['code' => fake()->unique()->lexify('vehicle-type-????????'), 'name' => fake()->words(3, true), 'is_active' => true, 'display_order' => 0];
    }
}
