<?php

namespace App\Policies;

use App\Enums\PayFrequency;
use App\Models\PayrollLine;
use App\Models\PayrollRun;
use App\Models\User;
use App\Services\PayrollService;

/**
 * Penggajian dibuka Direksi dan Finance. HRD hanya melihat dan mengurus upah mingguan Harian Lepas.
 * Karyawan hanya melihat slipnya sendiri setelah dikonfirmasi.
 */
class PayrollRunPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasAnyRole([User::ROLE_DIRECTOR, User::ROLE_FINANCE]) || $user->isHrd();
    }

    public function view(User $user, PayrollRun|PayrollLine $model): bool
    {
        if ($user->hasAnyRole([User::ROLE_DIRECTOR, User::ROLE_FINANCE])) {
            return true;
        }

        $run = $model instanceof PayrollLine ? $model->payrollRun : $model;

        if ($user->isHrd() && $run->frequency === PayFrequency::Weekly) {
            return true;
        }

        return $model instanceof PayrollLine
            && $model->employee_id === $user->employee?->id
            && ! $model->payrollRun->isDraft();
    }

    public function create(User $user): bool
    {
        return $user->hasRole(User::ROLE_DIRECTOR) || $user->isHrd();
    }

    public function update(User $user, PayrollRun|PayrollLine $model): bool
    {
        return false;
    }

    public function delete(User $user, PayrollRun|PayrollLine $model): bool
    {
        return $model instanceof PayrollRun && $model->isDraft() && PayrollService::canManage($user, $model->frequency);
    }

    public function deleteAny(User $user): bool
    {
        return false;
    }
}
