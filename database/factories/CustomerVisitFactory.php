<?php

namespace Database\Factories;

use App\Enums\VisitCategory;
use App\Enums\VisitOutcome;
use App\Models\CustomerVisit;
use App\Models\Employee;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<CustomerVisit>
 */
class CustomerVisitFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'employee_id' => Employee::factory(),
            'category' => VisitCategory::General,
            'activities' => [],
            'customer_name' => 'Toko '.fake()->lastName(),
            'address' => fake()->streetAddress(),
            'outcome' => VisitOutcome::Done,
            'notes' => fake()->sentence(),
            'latitude' => -6.1781,
            'longitude' => 106.6297,
            'accuracy_m' => 15,
            'captured_at' => now(),
        ];
    }
}
