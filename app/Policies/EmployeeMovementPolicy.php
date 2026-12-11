<?php

namespace App\Policies;

use App\Enums\MovementStatus;
use App\Models\EmployeeMovement;
use App\Models\User;
use App\Services\EmployeeMovementService;

/**
 * HRD mengusulkan mutasi/promosi, Direksi memutuskan. Karyawan melihat SK-nya sendiri di Dokumen & Surat (HP) dan bisa mencetaknya.
 */
class EmployeeMovementPolicy
{
    public function viewAny(User $user): bool
    {
        return EmployeeMovementService::canPropose($user) || EmployeeMovementService::canDecide($user);
    }

    public function view(User $user, EmployeeMovement $movement): bool
    {
        return $this->viewAny($user)
            || ($movement->employee_id === $user->employee?->id && in_array($movement->status, [MovementStatus::Approved, MovementStatus::Applied], true));
    }

    public function create(User $user): bool
    {
        return EmployeeMovementService::canPropose($user);
    }

    public function update(User $user, EmployeeMovement $movement): bool
    {
        return false;
    }

    public function delete(User $user, EmployeeMovement $movement): bool
    {
        return false;
    }

    public function deleteAny(User $user): bool
    {
        return false;
    }
}
