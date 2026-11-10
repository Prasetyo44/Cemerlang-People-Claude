<?php

namespace App\Policies;

use App\Models\EmployeeExit;
use App\Models\User;

/**
 * HRD memproses semua karyawan keluar, Direksi ikut melihat (untuk gaji terakhir), karyawan melihat pengajuannya sendiri.
 */
class EmployeeExitPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->isHrd() || $user->hasRole(User::ROLE_DIRECTOR) || $user->employee !== null;
    }

    public function view(User $user, EmployeeExit $exit): bool
    {
        return $user->isHrd() || $user->hasRole(User::ROLE_DIRECTOR) || $exit->employee_id === $user->employee?->id;
    }

    public function create(User $user): bool
    {
        return $user->isHrd();
    }

    public function update(User $user, EmployeeExit $exit): bool
    {
        return false;
    }

    public function delete(User $user, EmployeeExit $exit): bool
    {
        return false;
    }

    public function deleteAny(User $user): bool
    {
        return false;
    }
}
