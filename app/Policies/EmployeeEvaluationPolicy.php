<?php

namespace App\Policies;

use App\Models\EmployeeEvaluation;
use App\Models\User;
use App\Services\EmployeeEvaluationService;

/**
 * HRD dan Direksi melihat semua evaluasi; atasan melihat evaluasi yang harus atau pernah ia isi. Karyawan yang dievaluasi tidak melihatnya.
 */
class EmployeeEvaluationPolicy
{
    public function viewAny(User $user): bool
    {
        return EmployeeEvaluationService::canManage($user) || EmployeeEvaluationService::canDecide($user) || EmployeeEvaluationService::isEvaluator($user);
    }

    public function view(User $user, EmployeeEvaluation $evaluation): bool
    {
        return EmployeeEvaluationService::canManage($user) || EmployeeEvaluationService::canDecide($user)
            || ($evaluation->evaluator_id !== null && $evaluation->evaluator_id === $user->employee?->id);
    }

    public function create(User $user): bool
    {
        return EmployeeEvaluationService::canManage($user);
    }

    public function update(User $user, EmployeeEvaluation $evaluation): bool
    {
        return false;
    }

    public function delete(User $user, EmployeeEvaluation $evaluation): bool
    {
        return false;
    }

    public function deleteAny(User $user): bool
    {
        return false;
    }
}
