<?php

namespace Database\Factories;

use App\Enums\IncidentSeverity;
use App\Enums\IncidentStatus;
use App\Models\SafetyIncident;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<SafetyIncident>
 */
class SafetyIncidentFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'code' => 'K3/'.now()->format('Ym').'/'.fake()->unique()->numerify('####'),
            'occurred_at' => now()->subHour(),
            'location' => 'Area produksi',
            'severity' => IncidentSeverity::FirstAid,
            'description' => 'Tangan tergores saat membuka kemasan.',
            'status' => IncidentStatus::Reported,
        ];
    }
}
