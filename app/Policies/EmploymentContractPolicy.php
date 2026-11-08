<?php

namespace App\Policies;

use App\Enums\ContractStatus;
use App\Models\EmploymentContract;
use App\Models\User;

/**
 * HRD membuat kontrak, Direksi menandatangani untuk perusahaan, karyawan melihat dan menandatangani kontraknya sendiri
 * setelah Direksi menandatangani.
 */
class EmploymentContractPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->isHrd() || $user->hasRole(User::ROLE_DIRECTOR) || $user->employee !== null;
    }

    public function view(User $user, EmploymentContract $contract): bool
    {
        if ($user->isHrd() || $user->hasRole(User::ROLE_DIRECTOR)) {
            return true;
        }

        return $contract->isOwnedBy($user) && in_array($contract->status, [ContractStatus::AwaitingEmployee, ContractStatus::Signed], true);
    }

    public function create(User $user): bool
    {
        return $user->isHrd();
    }

    public function update(User $user, EmploymentContract $contract): bool
    {
        return false;
    }

    public function delete(User $user, EmploymentContract $contract): bool
    {
        return false;
    }

    public function deleteAny(User $user): bool
    {
        return false;
    }
}
