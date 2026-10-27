<?php

namespace App\Policies;

use App\Models\PayrollLine;
use App\Models\PayrollRun;
use App\Models\User;

/**
 * Penggajian dibuka Direksi dan Finance. Karyawan hanya melihat slipnya sendiri setelah dikonfirmasi Direksi.
 */
class PayrollRunPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasAnyRole([User::ROLE_DIRECTOR, User::ROLE_FINANCE]);
    }

    public function view(User $user, PayrollRun|PayrollLine $model): bool
    {
        if ($user->hasAnyRole([User::ROLE_DIRECTOR, User::ROLE_FINANCE])) {
            return true;
        }

        return $model instanceof PayrollLine
            && $model->employee_id === $user->employee?->id
            && ! $model->payrollRun->isDraft();
    }

    public function create(User $user): bool
    {
        return $user->hasRole(User::ROLE_DIRECTOR);
    }

    public function update(User $user, PayrollRun|PayrollLine $model): bool
    {
        return false;
    }

    public function delete(User $user, PayrollRun|PayrollLine $model): bool
    {
        return $model instanceof PayrollRun && $model->isDraft() && $user->hasRole(User::ROLE_DIRECTOR);
    }

    public function deleteAny(User $user): bool
    {
        return false;
    }
}
