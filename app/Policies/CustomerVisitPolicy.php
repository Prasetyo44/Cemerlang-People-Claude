<?php

namespace App\Policies;

use App\Models\CustomerVisit;
use App\Models\User;

/**
 * Kunjungan dilihat oleh karyawan itu sendiri, atasannya berjenjang, HRD, dan Direksi. Hanya dibuat dari aplikasi Android dan tidak diubah.
 */
class CustomerVisitPolicy
{
    public function viewAny(User $user): bool
    {
        return true;
    }

    public function view(User $user, CustomerVisit $customerVisit): bool
    {
        return $user->isHrd() || $user->hasRole(User::ROLE_DIRECTOR) || $user->canSeeEmployee($customerVisit->employee);
    }

    public function create(User $user): bool
    {
        return false;
    }

    public function update(User $user, CustomerVisit $customerVisit): bool
    {
        return false;
    }

    public function delete(User $user, CustomerVisit $customerVisit): bool
    {
        return false;
    }

    public function deleteAny(User $user): bool
    {
        return false;
    }
}
