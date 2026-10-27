<?php

namespace App\Policies;

use App\Models\OvertimeRequest;
use App\Models\User;

/**
 * SPL dilihat oleh HRD, pemohon dan atasannya, peserta dan atasannya, serta penyetuju. SPL tidak diedit; batalkan lalu ajukan ulang.
 */
class OvertimeRequestPolicy
{
    public function viewAny(User $user): bool
    {
        return true;
    }

    public function view(User $user, OvertimeRequest $request): bool
    {
        if ($user->isHrd() || $user->canSeeEmployee($request->requester)) {
            return true;
        }

        $visible = $user->visibleEmployeeIds();

        if ($request->participants()->whereIn('employee_id', $visible)->exists()) {
            return true;
        }

        $employeeId = $user->employee?->id;

        return $request->approvalSteps->contains(fn ($step): bool => $step->approver_employee_id === $employeeId
            || ($step->approver_role !== null && $user->hasRole($step->approver_role)));
    }

    public function create(User $user): bool
    {
        return false;
    }

    public function update(User $user, OvertimeRequest $request): bool
    {
        return false;
    }

    public function delete(User $user, OvertimeRequest $request): bool
    {
        return false;
    }

    public function deleteAny(User $user): bool
    {
        return false;
    }
}
