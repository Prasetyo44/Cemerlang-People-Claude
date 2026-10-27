<?php

namespace Database\Factories;

use App\Enums\PayFrequency;
use App\Enums\PayrollStatus;
use App\Models\PayrollRun;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<PayrollRun>
 */
class PayrollRunFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'code' => 'GJ/'.fake()->unique()->numerify('2026####'),
            'frequency' => PayFrequency::Monthly,
            'period_start' => '2026-10-01',
            'period_end' => '2026-10-31',
            'pay_date' => '2026-10-31',
            'status' => PayrollStatus::Draft,
        ];
    }
}
