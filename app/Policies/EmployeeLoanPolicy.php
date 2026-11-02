<?php

namespace App\Policies;

use App\Models\EmployeeLoan;
use App\Models\User;

/**
 * Karyawan melihat kasbonnya sendiri. HRD, Direksi, dan Finance melihat semua; keputusan ada di Direksi lewat EmployeeLoanService.
 */
class EmployeeLoanPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->employee !== null || self::seesAll($user);
    }

    public function view(User $user, EmployeeLoan $loan): bool
    {
        return self::seesAll($user) || $loan->employee_id === $user->employee?->id;
    }

    public function create(User $user): bool
    {
        return $user->employee !== null || $user->isHrd();
    }

    public function update(User $user, EmployeeLoan $loan): bool
    {
        return false;
    }

    public function delete(User $user, EmployeeLoan $loan): bool
    {
        return false;
    }

    public function deleteAny(User $user): bool
    {
        return false;
    }

    public static function seesAll(User $user): bool
    {
        return $user->isHrd() || $user->hasAnyRole([User::ROLE_DIRECTOR, User::ROLE_FINANCE]);
    }
}
