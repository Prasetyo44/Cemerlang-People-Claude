<?php

namespace App\Policies;

use App\Models\PpeIssuance;
use App\Models\User;
use App\Services\SafetyService;

/**
 * Catatan APD dikelola petugas K3 (HRD + departemen pilihan). Direksi ikut melihat. Karyawan melihat APD-nya sendiri di HP.
 */
class PpeIssuancePolicy
{
    public function viewAny(User $user): bool
    {
        return SafetyService::seesAll($user);
    }

    public function view(User $user, PpeIssuance $issuance): bool
    {
        return SafetyService::seesAll($user) || $issuance->employee_id === $user->employee?->id;
    }

    public function create(User $user): bool
    {
        return SafetyService::isOfficer($user);
    }

    public function update(User $user, PpeIssuance $issuance): bool
    {
        return SafetyService::isOfficer($user);
    }

    public function delete(User $user, PpeIssuance $issuance): bool
    {
        return SafetyService::isOfficer($user);
    }

    public function deleteAny(User $user): bool
    {
        return false;
    }
}
