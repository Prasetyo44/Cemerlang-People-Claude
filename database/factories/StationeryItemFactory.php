<?php

namespace Database\Factories;

use App\Models\Branch;
use App\Models\StationeryItem;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<StationeryItem>
 */
class StationeryItemFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'code' => 'ATK-'.fake()->unique()->numerify('####'),
            'name' => 'Pulpen '.fake()->colorName(),
            'unit' => 'pcs',
            'branch_id' => Branch::factory(),
            'minimum_stock' => 0,
            'is_active' => true,
        ];
    }
}
