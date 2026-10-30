<?php

namespace App\Policies;

use App\Models\PayrollAdjustment;
use App\Models\User;

/**
 * Gaji susulan dan koreksi gaji dibuat Direksi, dilihat juga oleh Finance sebagai bahan pembayaran.
 */
class PayrollAdjustmentPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasAnyRole([User::ROLE_DIRECTOR, User::ROLE_FINANCE]);
    }

    public function view(User $user, PayrollAdjustment $adjustment): bool
    {
        return $this->viewAny($user);
    }

    public function create(User $user): bool
    {
        return $user->hasRole(User::ROLE_DIRECTOR);
    }

    public function update(User $user, PayrollAdjustment $adjustment): bool
    {
        return false;
    }

    public function delete(User $user, PayrollAdjustment $adjustment): bool
    {
        return false;
    }

    public function deleteAny(User $user): bool
    {
        return false;
    }
}
