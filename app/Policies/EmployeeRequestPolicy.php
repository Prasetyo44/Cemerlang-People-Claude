<?php

namespace App\Policies;

use App\Models\EmployeeRequest;
use App\Models\User;

/**
 * Pengajuan dilihat oleh pemohon, atasannya (berjenjang), penyetuju, dan HRD. Pengajuan tidak diedit; batalkan lalu ajukan ulang.
 */
class EmployeeRequestPolicy
{
    public function viewAny(User $user): bool
    {
        return true;
    }

    public function view(User $user, EmployeeRequest $request): bool
    {
        if ($user->isHrd() || $user->canSeeEmployee($request->employee)) {
            return true;
        }

        $employeeId = $user->employee?->id;

        return $request->approvalSteps->contains(fn ($step): bool => $step->approver_employee_id === $employeeId
            || ($step->approver_role !== null && $user->hasRole($step->approver_role)));
    }

    public function create(User $user): bool
    {
        return $user->employee !== null;
    }

    public function update(User $user, EmployeeRequest $request): bool
    {
        return false;
    }

    public function delete(User $user, EmployeeRequest $request): bool
    {
        return false;
    }

    public function deleteAny(User $user): bool
    {
        return false;
    }
}
