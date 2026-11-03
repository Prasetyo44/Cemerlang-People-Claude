<?php

namespace App\Policies;

use App\Models\GuestVisit;
use App\Models\User;
use App\Services\GuestVisitService;

/**
 * Data kunjungan customer hanya untuk HRD dan Tim IT.
 */
class GuestVisitPolicy
{
    public function viewAny(User $user): bool
    {
        return GuestVisitService::canManage($user);
    }

    public function view(User $user, GuestVisit $visit): bool
    {
        return GuestVisitService::canManage($user);
    }

    public function create(User $user): bool
    {
        return GuestVisitService::canManage($user);
    }

    public function update(User $user, GuestVisit $visit): bool
    {
        return GuestVisitService::canManage($user);
    }

    public function delete(User $user, GuestVisit $visit): bool
    {
        return GuestVisitService::canManage($user);
    }

    public function deleteAny(User $user): bool
    {
        return false;
    }
}
