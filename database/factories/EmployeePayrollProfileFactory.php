<?php

namespace Database\Factories;

use App\Enums\PtkpStatus;
use App\Enums\TaxMethod;
use App\Models\Employee;
use App\Models\EmployeePayrollProfile;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<EmployeePayrollProfile>
 */
class EmployeePayrollProfileFactory extends Factory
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
            'is_included' => true,
            'base_salary' => 6_000_000,
            'daily_wage' => 0,
            'fixed_allowance' => 0,
            'overtime_hourly_rate' => 0,
            'ptkp_status' => PtkpStatus::Tk0,
            'tax_method' => TaxMethod::Ter,
            'bank_account_number' => fake()->numerify('##########'),
            'bank_account_name' => fake()->name(),
        ];
    }

    public function withBpjs(): static
    {
        return $this->state(['bpjs_health' => true, 'bpjs_employment' => true, 'bpjs_pension' => true]);
    }
}
