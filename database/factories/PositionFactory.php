<?php

namespace Database\Factories;

use App\Enums\PositionLevel;
use App\Models\Position;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Position>
 */
class PositionFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => fake()->unique()->jobTitle(),
            'level' => PositionLevel::Staff,
        ];
    }

    public function level(PositionLevel $level): static
    {
        return $this->state(fn (): array => ['level' => $level]);
    }
}
