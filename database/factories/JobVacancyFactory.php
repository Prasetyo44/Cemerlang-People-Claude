<?php

namespace Database\Factories;

use App\Models\JobVacancy;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<JobVacancy>
 */
class JobVacancyFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'title' => 'Operator Produksi',
            'employment_type' => 'kontrak',
            'location' => 'Tangerang',
            'description' => 'Mengoperasikan mesin produksi tinta sesuai prosedur.',
            'requirements' => "Pendidikan minimal SMA/SMK\nBersedia kerja shift",
            'quota' => 2,
            'closes_on' => now()->addMonth()->toDateString(),
            'is_open' => true,
        ];
    }

    public function closed(): static
    {
        return $this->state(['is_open' => false]);
    }
}
