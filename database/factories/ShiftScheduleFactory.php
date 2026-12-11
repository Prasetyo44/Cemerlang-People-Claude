<?php

namespace Database\Factories;

use App\Models\Employee;
use App\Models\Shift;
use App\Models\ShiftSchedule;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ShiftSchedule>
 */
class ShiftScheduleFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'employee_id' => Employee::factory(),
            'work_date' => today()->toDateString(),
            'shift_id' => Shift::factory(),
            'is_day_off' => false,
        ];
    }

    public function dayOff(): static
    {
        return $this->state(fn (): array => ['shift_id' => null, 'is_day_off' => true]);
    }
}
