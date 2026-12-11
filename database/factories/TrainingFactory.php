<?php

namespace Database\Factories;

use App\Enums\TrainingStatus;
use App\Enums\TrainingType;
use App\Models\Training;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Training>
 */
class TrainingFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $start = today()->addDays(7);

        return [
            'title' => 'Pelatihan '.fake()->words(2, true),
            'type' => TrainingType::Internal,
            'provider' => 'HRD',
            'location' => 'Ruang meeting',
            'starts_on' => $start->toDateString(),
            'ends_on' => $start->toDateString(),
            'start_time' => '09:00',
            'hours' => 4,
            'status' => TrainingStatus::Planned,
        ];
    }

    public function completed(): static
    {
        return $this->state(fn (): array => [
            'starts_on' => today()->subDays(10)->toDateString(),
            'ends_on' => today()->subDays(10)->toDateString(),
            'status' => TrainingStatus::Completed,
            'completed_at' => now(),
        ]);
    }
}
