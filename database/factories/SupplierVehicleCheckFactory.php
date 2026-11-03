<?php

namespace Database\Factories;

use App\Enums\GateVehicleType;
use App\Models\SupplierVehicleCheck;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<SupplierVehicleCheck>
 */
class SupplierVehicleCheckFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'code' => 'SUP/'.fake()->unique()->numerify('########/##'),
            'vehicle_plate' => strtoupper(fake()->bothify('B #### ???')),
            'vehicle_type' => GateVehicleType::Truck,
            'driver_name' => fake()->name(),
            'supplier_name' => 'PT '.fake()->company(),
            'goods' => 'Kertas karton 20 bal',
            'arrived_at' => now()->subHour(),
        ];
    }
}
