<?php

namespace App\Policies;

use App\Models\SupplierVehicleCheck;
use App\Models\User;
use App\Services\GatePassService;

/**
 * Security dan HRD/GA mencatat dan melihat kendaraan supplier. Direksi ikut memantau.
 */
class SupplierVehicleCheckPolicy
{
    public function viewAny(User $user): bool
    {
        return GatePassService::canRecord($user) || $user->hasRole(User::ROLE_DIRECTOR);
    }

    public function view(User $user, SupplierVehicleCheck $check): bool
    {
        return $this->viewAny($user);
    }

    public function create(User $user): bool
    {
        return GatePassService::canRecord($user);
    }

    public function update(User $user, SupplierVehicleCheck $check): bool
    {
        return false;
    }

    public function delete(User $user, SupplierVehicleCheck $check): bool
    {
        return false;
    }

    public function deleteAny(User $user): bool
    {
        return false;
    }
}
