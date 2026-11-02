<?php

namespace Database\Factories;

use App\Enums\HrLetterType;
use App\Models\Employee;
use App\Models\HrLetter;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<HrLetter>
 */
class HrLetterFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'number' => fake()->unique()->numerify('###').'/SKK/HRD/XI/2026',
            'type' => HrLetterType::EmploymentCertificate,
            'employee_id' => Employee::factory(),
            'issued_on' => now()->toDateString(),
            'subject' => 'Pengajuan KPR',
        ];
    }
}
