<?php

namespace Database\Factories;

use App\Models\CollectiveLeave;
use App\Models\LeaveType;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<CollectiveLeave>
 */
class CollectiveLeaveFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $date = now()->addMonth()->startOfWeek();

        return [
            'name' => 'Cuti bersama '.fake()->word(),
            'year' => $date->year,
            'dates' => [$date->toDateString()],
            'leave_type_id' => LeaveType::factory(),
        ];
    }
}
