<?php

namespace Database\Factories;

use App\Enums\AttendanceMode;
use App\Enums\EmploymentType;
use App\Models\Branch;
use App\Models\Department;
use App\Models\Employee;
use App\Models\Position;
use App\Models\Shift;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Employee>
 */
class EmployeeFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'nik' => fake()->unique()->numerify('EMP#####'),
            'name' => fake()->name(),
            'email' => fake()->unique()->safeEmail(),
            'branch_id' => Branch::factory(),
            'department_id' => Department::factory(),
            'position_id' => Position::factory(),
            'shift_id' => Shift::factory(),
            'employment_type' => EmploymentType::Permanent,
            'attendance_mode' => AttendanceMode::Machine,
            'join_date' => now()->subYears(2)->toDateString(),
            'is_active' => true,
        ];
    }

    /**
     * Karyawan lapangan yang absen lewat GPS aplikasi Android.
     */
    public function field(): static
    {
        return $this->state(fn (): array => ['attendance_mode' => AttendanceMode::Field]);
    }

    /**
     * Karyawan yang absen di mesin, dengan GPS aplikasi sebagai cadangan bila mesin bermasalah.
     */
    public function machineAndGps(): static
    {
        return $this->state(fn (): array => ['attendance_mode' => AttendanceMode::MachineAndGps]);
    }
}
