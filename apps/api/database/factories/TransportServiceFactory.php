<?php

namespace Database\Factories;

use App\Models\TransportService;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<TransportService> */
class TransportServiceFactory extends Factory
{
    protected $model = TransportService::class;

    /** @return array<string, mixed> */
    public function definition(): array
    {
        return ['code' => fake()->unique()->lexify('service-????????'), 'name' => fake()->words(3, true), 'is_active' => true, 'display_order' => 0];
    }
}
