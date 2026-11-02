<?php

namespace Database\Factories;

use App\Enums\EmployeeLoanStatus;
use App\Models\Employee;
use App\Models\EmployeeLoan;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<EmployeeLoan>
 */
class EmployeeLoanFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'code' => 'KSB/'.now()->format('Ym').'/'.fake()->unique()->numerify('####'),
            'employee_id' => Employee::factory(),
            'amount' => 3_000_000,
            'installments' => 3,
            'installment_amount' => 1_000_000,
            'reason' => 'Biaya sekolah anak',
            'status' => EmployeeLoanStatus::Pending,
        ];
    }

    public function active(): static
    {
        return $this->state(['status' => EmployeeLoanStatus::Active, 'decided_at' => now()]);
    }
}
