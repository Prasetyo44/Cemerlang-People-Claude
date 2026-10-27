<?php

namespace Database\Factories;

use App\Enums\LeaveCategory;
use App\Models\LeaveType;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<LeaveType>
 */
class LeaveTypeFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'code' => strtoupper(fake()->unique()->lexify('??')),
            'name' => 'Cuti Tahunan',
            'category' => LeaveCategory::Leave,
            'deducts_balance' => true,
            'requires_attachment' => false,
            'max_days' => null,
            'is_active' => true,
        ];
    }

    public function sick(): static
    {
        return $this->state(fn (): array => [
            'name' => 'Sakit',
            'category' => LeaveCategory::Sick,
            'deducts_balance' => false,
            'requires_attachment' => true,
        ]);
    }

    public function permission(): static
    {
        return $this->state(fn (): array => [
            'name' => 'Izin',
            'category' => LeaveCategory::Permission,
            'deducts_balance' => false,
        ]);
    }
}
