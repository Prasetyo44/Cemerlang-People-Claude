<?php

namespace Database\Factories;

use App\Enums\KpiDirection;
use App\Enums\KpiSource;
use App\Models\Department;
use App\Models\DepartmentKpi;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<DepartmentKpi>
 */
class DepartmentKpiFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'department_id' => Department::factory(),
            'name' => 'Hasil produksi',
            'unit' => 'kg',
            'direction' => KpiDirection::Higher,
            'source' => KpiSource::Manual,
            'weight' => 1,
            'sort' => 0,
            'is_active' => true,
        ];
    }

    public function lowerIsBetter(): static
    {
        return $this->state(['direction' => KpiDirection::Lower]);
    }

    public function automatic(KpiSource $source): static
    {
        [$unit, $direction] = $source->defaults();

        return $this->state(['source' => $source, 'unit' => $unit, 'direction' => $direction]);
    }
}
