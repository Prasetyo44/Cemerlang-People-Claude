<?php

namespace Database\Factories;

use App\Models\Employee;
use App\Models\PpeIssuance;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<PpeIssuance>
 */
class PpeIssuanceFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'employee_id' => Employee::factory(),
            'item' => 'Sepatu safety',
            'size' => '42',
            'quantity' => 1,
            'issued_on' => today()->toDateString(),
            'replace_on' => today()->addMonths(12)->toDateString(),
        ];
    }
}
