<?php

namespace Database\Factories;

use App\Enums\MovementStatus;
use App\Enums\MovementType;
use App\Models\Employee;
use App\Models\EmployeeMovement;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<EmployeeMovement>
 */
class EmployeeMovementFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'employee_id' => Employee::factory(),
            'type' => MovementType::Transfer,
            'effective_date' => today()->addDays(14)->toDateString(),
            'reason' => 'Kebutuhan organisasi.',
            'status' => MovementStatus::Pending,
        ];
    }
}
