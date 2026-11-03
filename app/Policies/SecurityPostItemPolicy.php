<?php

namespace App\Policies;

use App\Models\SecurityPostItem;
use App\Models\User;
use App\Services\SecurityHandoverService;

/**
 * Daftar barang inventaris pos jaga diatur HRD/GA atau Danru.
 */
class SecurityPostItemPolicy
{
    public function viewAny(User $user): bool
    {
        return SecurityHandoverService::canManageSchedule($user);
    }

    public function create(User $user): bool
    {
        return SecurityHandoverService::canManageSchedule($user);
    }

    public function update(User $user, SecurityPostItem $item): bool
    {
        return SecurityHandoverService::canManageSchedule($user);
    }

    public function delete(User $user, SecurityPostItem $item): bool
    {
        return SecurityHandoverService::canManageSchedule($user);
    }

    public function deleteAny(User $user): bool
    {
        return false;
    }
}
