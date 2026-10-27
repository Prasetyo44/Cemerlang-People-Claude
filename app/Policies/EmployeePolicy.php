<?php

namespace App\Policies;

use App\Models\Employee;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;

/**
 * HRD mengelola semua data karyawan. Atasan bisa melihat data bawahannya.
 */
class EmployeePolicy extends HrdManagedPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->isHrd() || ($user->employee?->subordinates()->exists() ?? false);
    }

    /**
     * @param  Employee  $model
     */
    public function view(User $user, Model $model): bool
    {
        return $user->isHrd() || $user->canSeeEmployee($model);
    }
}
