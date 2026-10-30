<?php

namespace App\Policies;

use App\Models\InventoryLoan;
use App\Models\User;

/**
 * Peminjaman terlihat oleh yang boleh melihat barangnya dan oleh setiap pihak yang terlibat.
 */
class InventoryLoanPolicy
{
    public function viewAny(User $user): bool
    {
        return InventoryItemPolicy::seesAll($user) || $user->employee !== null;
    }

    public function view(User $user, InventoryLoan $loan): bool
    {
        return InventoryItemPolicy::seesAll($user)
            || $user->employee?->department_id === $loan->item->department_id
            || in_array($user->employee?->id, $loan->involvedEmployeeIds(), true);
    }

    public function create(User $user): bool
    {
        return InventoryItemPolicy::managesDepartment($user, null);
    }

    public function update(User $user, InventoryLoan $loan): bool
    {
        return false;
    }

    public function delete(User $user, InventoryLoan $loan): bool
    {
        return false;
    }

    public function deleteAny(User $user): bool
    {
        return false;
    }
}
