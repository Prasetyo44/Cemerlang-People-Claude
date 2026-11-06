<?php

namespace App\Policies;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;

/**
 * Aturan sistem (misalnya alur approval): HRD boleh melihat, hanya Tim IT (pemegang aplikasi) yang boleh mengubah.
 */
class SystemRulePolicy
{
    public function viewAny(User $user): bool
    {
        return $user->isHrd();
    }

    public function view(User $user, Model $model): bool
    {
        return $user->isHrd();
    }

    public function create(User $user): bool
    {
        return $user->isSystemOwner();
    }

    public function update(User $user, Model $model): bool
    {
        return $user->isSystemOwner();
    }

    public function delete(User $user, Model $model): bool
    {
        return $user->isSystemOwner();
    }

    public function deleteAny(User $user): bool
    {
        return $user->isSystemOwner();
    }

    public function restore(User $user, Model $model): bool
    {
        return $user->isSystemOwner();
    }

    public function restoreAny(User $user): bool
    {
        return $user->isSystemOwner();
    }

    public function forceDelete(User $user, Model $model): bool
    {
        return false;
    }

    public function forceDeleteAny(User $user): bool
    {
        return false;
    }
}
