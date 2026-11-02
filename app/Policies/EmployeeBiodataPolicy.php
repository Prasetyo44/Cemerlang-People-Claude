<?php

namespace App\Policies;

use App\Models\EmployeeBiodata;
use App\Models\User;

/**
 * Biodata hanya untuk HRD dan karyawan pemiliknya. Perubahan oleh karyawan lewat Biodata Saya, verifikasi oleh HRD.
 */
class EmployeeBiodataPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->isHrd();
    }

    public function view(User $user, EmployeeBiodata $biodata): bool
    {
        return $user->isHrd() || $user->employee?->is($biodata->employee) === true;
    }

    public function create(User $user): bool
    {
        return false;
    }

    public function update(User $user, EmployeeBiodata $biodata): bool
    {
        return false;
    }

    public function delete(User $user, EmployeeBiodata $biodata): bool
    {
        return false;
    }

    public function deleteAny(User $user): bool
    {
        return false;
    }
}
