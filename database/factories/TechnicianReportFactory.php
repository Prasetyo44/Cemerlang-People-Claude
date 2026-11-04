<?php

namespace Database\Factories;

use App\Enums\TechnicianReportForm;
use App\Enums\TechnicianVisitPurpose;
use App\Models\Employee;
use App\Models\TechnicianReport;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<TechnicianReport>
 */
class TechnicianReportFactory extends Factory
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
            'form' => TechnicianReportForm::Paint,
            'visit_date' => now()->toDateString(),
            'customer_name' => 'PT '.fake()->lastName(),
            'contact_person' => fake()->name(),
            'address' => fake()->streetAddress(),
            'phone' => '0812'.fake()->numerify('########'),
            'topic' => 'Trial cat lantai epoxy',
            'purposes' => [TechnicianVisitPurpose::Trial],
            'details' => TechnicianReportForm::Paint->cleanDetails(['visco_base' => '95 KU', 'color' => 'Abu-abu']),
            'report' => fake()->paragraph(),
            'conclusion' => fake()->sentence(),
        ];
    }

    /**
     * Customer Visit Report teknisi tinta dengan dua baris unit printing.
     */
    public function ink(): static
    {
        return $this->state(fn (): array => [
            'form' => TechnicianReportForm::Ink,
            'topic' => 'Trial tinta gravure',
            'purposes' => [TechnicianVisitPurpose::Trial, TechnicianVisitPurpose::Supervision],
            'details' => TechnicianReportForm::Ink->cleanDetails([
                'machine' => 'Rotogravure 8 warna',
                'speed' => '180 m/menit',
                'units' => [
                    ['unit' => 'Putih', 'temp' => '28', 'viscosity' => '16"', 'batch_number' => 'B-2211'],
                    ['unit' => 'Merah', 'temp' => '28', 'viscosity' => '17"', 'batch_number' => 'B-2212'],
                ],
            ]),
            'conclusion' => null,
        ]);
    }
}
