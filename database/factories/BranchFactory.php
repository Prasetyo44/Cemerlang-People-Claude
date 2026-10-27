<?php

namespace Database\Factories;

use App\Models\Branch;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Branch>
 */
class BranchFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'code' => strtoupper(fake()->unique()->lexify('???')),
            'name' => 'Cabang '.fake()->city(),
            'address' => fake()->address(),
            'latitude' => -6.1783,
            'longitude' => 106.6319,
            'radius_m' => 100,
            'is_active' => true,
        ];
    }
}
