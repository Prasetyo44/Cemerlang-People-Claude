<?php

namespace App\Policies;

use App\Models\Reimbursement;
use App\Models\ReimbursementItem;
use App\Models\User;

/**
 * Reimbursement dilihat oleh pemohon dan atasannya, penyetuju, HRD, Direksi, dan Finance. Tidak diedit; batalkan lalu ajukan ulang.
 */
class ReimbursementPolicy
{
    public function viewAny(User $user): bool
    {
        return true;
    }

    public function view(User $user, Reimbursement|ReimbursementItem $model): bool
    {
        $reimbursement = $model instanceof ReimbursementItem ? $model->reimbursement : $model;

        if ($user->isHrd() || $user->hasAnyRole([User::ROLE_FINANCE, User::ROLE_DIRECTOR]) || $user->canSeeEmployee($reimbursement->employee)) {
            return true;
        }

        $employeeId = $user->employee?->id;

        return $reimbursement->approvalSteps->contains(fn ($step): bool => $step->approver_employee_id === $employeeId
            || ($step->approver_role !== null && $user->hasRole($step->approver_role)));
    }

    public function create(User $user): bool
    {
        return false;
    }

    public function update(User $user, Reimbursement $reimbursement): bool
    {
        return false;
    }

    public function delete(User $user, Reimbursement $reimbursement): bool
    {
        return false;
    }

    public function deleteAny(User $user): bool
    {
        return false;
    }
}
