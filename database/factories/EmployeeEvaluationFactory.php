<?php

namespace Database\Factories;

use App\Enums\EvaluationKind;
use App\Enums\EvaluationStatus;
use App\Models\Employee;
use App\Models\EmployeeEvaluation;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<EmployeeEvaluation>
 */
class EmployeeEvaluationFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'employee_id' => Employee::factory(),
            'kind' => EvaluationKind::Probation,
            'due_date' => today()->addDays(10),
            'status' => EvaluationStatus::AwaitingSupervisor,
            'criteria' => ['Kualitas kerja', 'Kedisiplinan & kehadiran', 'Kerja sama tim'],
        ];
    }
}
