<?php

namespace App\Policies;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;

/**
 * Data teknis yang hanya dikelola tim IT: akun pengguna dan mesin absensi.
 */
class SuperAdminPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasRole(User::ROLE_SUPER_ADMIN);
    }

    public function view(User $user, Model $model): bool
    {
        return $user->hasRole(User::ROLE_SUPER_ADMIN);
    }

    public function create(User $user): bool
    {
        return $user->hasRole(User::ROLE_SUPER_ADMIN);
    }

    public function update(User $user, Model $model): bool
    {
        return $user->hasRole(User::ROLE_SUPER_ADMIN);
    }

    public function delete(User $user, Model $model): bool
    {
        return false;
    }

    public function deleteAny(User $user): bool
    {
        return false;
    }
}
