<?php

namespace Database\Factories;

use App\Models\SecurityGuard;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<SecurityGuard>
 */
class SecurityGuardFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'guard_code' => strtoupper(fake()->unique()->bothify('SEC-####')),
            'name' => fake()->name(),
            'vendor_name' => 'PT '.fake()->company(),
            'phone' => fake()->numerify('0812########'),
            'is_active' => true,
        ];
    }
}
