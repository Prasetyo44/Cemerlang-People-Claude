<?php

namespace App\Policies;

use App\Models\EmployeePayrollProfile;
use App\Models\User;

/**
 * Data gaji hanya untuk Direksi. Direksi tidak dapat mengubah data gajinya sendiri.
 */
class EmployeePayrollProfilePolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasRole(User::ROLE_DIRECTOR);
    }

    public function view(User $user, EmployeePayrollProfile $profile): bool
    {
        return $user->hasRole(User::ROLE_DIRECTOR);
    }

    public function create(User $user): bool
    {
        return $user->hasRole(User::ROLE_DIRECTOR);
    }

    public function update(User $user, EmployeePayrollProfile $profile): bool
    {
        return $user->hasRole(User::ROLE_DIRECTOR) && $profile->employee_id !== $user->employee?->id;
    }

    public function delete(User $user, EmployeePayrollProfile $profile): bool
    {
        return false;
    }

    public function deleteAny(User $user): bool
    {
        return false;
    }
}
