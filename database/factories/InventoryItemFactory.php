<?php

namespace Database\Factories;

use App\Enums\InventoryCategory;
use App\Enums\InventoryCondition;
use App\Enums\InventoryStatus;
use App\Models\Department;
use App\Models\InventoryItem;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<InventoryItem>
 */
class InventoryItemFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'code' => 'INV-'.fake()->unique()->numerify('######'),
            'name' => 'Laptop '.fake()->word(),
            'department_id' => Department::factory(),
            'category' => InventoryCategory::ComputerIt,
            'quantity' => 1,
            'unit' => 'unit',
            'location' => 'Ruang '.fake()->word(),
            'custodian' => fake()->name(),
            'condition' => InventoryCondition::Good,
            'status' => InventoryStatus::Spare,
        ];
    }
}
