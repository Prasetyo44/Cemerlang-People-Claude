<?php

namespace App\Policies;

use App\Models\SecurityHandover;
use App\Models\User;
use App\Services\SecurityHandoverService;

/**
 * Buku jaga dilihat petugas security di lokasinya, HRD/GA, dan Direksi. Diisi petugas lewat tindakan di layanan.
 */
class SecurityHandoverPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->isHrd() || $user->hasRole(User::ROLE_DIRECTOR) || ($user->isSecurityGuard() && $user->securityGuard?->is_active === true);
    }

    public function view(User $user, SecurityHandover $handover): bool
    {
        return SecurityHandoverService::visibleTo(SecurityHandover::query()->whereKey($handover->id), $user)->exists();
    }

    public function create(User $user): bool
    {
        return $user->isSecurityGuard() && $user->securityGuard?->is_active === true;
    }

    public function update(User $user, SecurityHandover $handover): bool
    {
        return false;
    }

    public function delete(User $user, SecurityHandover $handover): bool
    {
        return false;
    }

    public function deleteAny(User $user): bool
    {
        return false;
    }
}
