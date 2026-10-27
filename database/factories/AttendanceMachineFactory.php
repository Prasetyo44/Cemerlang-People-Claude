<?php

namespace Database\Factories;

use App\Models\AttendanceMachine;
use App\Models\Branch;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Facades\Hash;

/**
 * @extends Factory<AttendanceMachine>
 */
class AttendanceMachineFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'branch_id' => Branch::factory(),
            'name' => 'Magic Fiface',
            'serial_number' => fake()->unique()->bothify('BRM##########'),
            'ip_address' => '192.168.2.6',
            'api_key_hash' => Hash::make('rahasia-mesin'),
            'is_active' => true,
        ];
    }
}
