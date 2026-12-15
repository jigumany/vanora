<?php

namespace Database\Factories;

use App\Models\EquipmentType;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<EquipmentType> */
class EquipmentTypeFactory extends Factory
{
    protected $model = EquipmentType::class;

    /** @return array<string, mixed> */
    public function definition(): array
    {
        return ['code' => fake()->unique()->lexify('equipment-????????'), 'name' => fake()->words(3, true), 'is_active' => true, 'display_order' => 0];
    }
}
