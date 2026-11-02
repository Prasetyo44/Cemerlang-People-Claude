<?php

namespace Database\Factories;

use App\Enums\GatePassKind;
use App\Enums\GateVehicleType;
use App\Models\GatePass;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<GatePass>
 */
class GatePassFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'code' => 'GTP/'.now()->format('Ym').'/'.fake()->unique()->numerify('####'),
            'kind' => GatePassKind::Other,
            'person_name' => fake()->name(),
            'vehicle_type' => GateVehicleType::None,
            'destination' => fake()->city(),
            'purpose' => 'Keperluan kantor',
            'out_at' => now(),
            'out_by_user_id' => User::factory(),
        ];
    }
}
