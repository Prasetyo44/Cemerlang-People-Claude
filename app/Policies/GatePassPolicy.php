<?php

namespace App\Policies;

use App\Models\GatePass;
use App\Models\User;
use App\Services\GatePassService;

/**
 * Security dan HRD/GA mencatat dan melihat semua catatan keluar-masuk. Direksi ikut memantau.
 */
class GatePassPolicy
{
    public function viewAny(User $user): bool
    {
        return GatePassService::canRecord($user) || $user->hasRole(User::ROLE_DIRECTOR);
    }

    public function view(User $user, GatePass $pass): bool
    {
        return $this->viewAny($user);
    }

    public function create(User $user): bool
    {
        return GatePassService::canRecord($user);
    }

    public function update(User $user, GatePass $pass): bool
    {
        return false;
    }

    public function delete(User $user, GatePass $pass): bool
    {
        return false;
    }

    public function deleteAny(User $user): bool
    {
        return false;
    }
}
