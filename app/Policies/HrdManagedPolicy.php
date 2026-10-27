<?php

namespace App\Policies;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;

/**
 * Data master yang hanya dikelola HRD dan tim IT: cabang, departemen, jabatan, shift, hari libur, jenis cuti, saldo cuti, aturan approval.
 */
class HrdManagedPolicy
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
        return $user->isHrd();
    }

    public function update(User $user, Model $model): bool
    {
        return $user->isHrd();
    }

    public function delete(User $user, Model $model): bool
    {
        return $user->isHrd();
    }

    public function deleteAny(User $user): bool
    {
        return $user->isHrd();
    }

    public function restore(User $user, Model $model): bool
    {
        return $user->isHrd();
    }

    public function restoreAny(User $user): bool
    {
        return $user->isHrd();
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
