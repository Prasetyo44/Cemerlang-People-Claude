<?php

namespace Database\Factories;

use App\Enums\BiodataStatus;
use App\Models\Employee;
use App\Models\EmployeeBiodata;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<EmployeeBiodata>
 */
class EmployeeBiodataFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'employee_id' => Employee::factory(),
            'status' => BiodataStatus::Submitted,
            'ktp_number' => fake()->numerify('3603############'),
            'birth_place' => fake()->city(),
            'religion' => 'islam',
            'marital_status' => 'menikah',
            'children_count' => fake()->numberBetween(0, 3),
            'blood_type' => 'O',
            'last_education' => 'sma',
            'ktp_address' => fake()->address(),
            'domicile_address' => fake()->address(),
            'emergency_name' => fake()->name(),
            'emergency_relation' => 'Istri',
            'emergency_phone' => fake()->numerify('0812########'),
            'bank_account_number' => fake()->numerify('##########'),
            'bank_account_name' => fake()->name(),
            'submitted_at' => now(),
        ];
    }

    public function verified(): static
    {
        return $this->state(fn (): array => ['status' => BiodataStatus::Verified, 'verified_at' => now()]);
    }
}
