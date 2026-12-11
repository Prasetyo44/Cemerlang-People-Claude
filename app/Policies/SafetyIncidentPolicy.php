<?php

namespace App\Policies;

use App\Enums\IncidentStatus;
use App\Models\SafetyIncident;
use App\Models\User;
use App\Services\SafetyService;

/**
 * Semua karyawan boleh melaporkan kejadian K3. Petugas K3 (HRD + departemen pilihan) menindaklanjuti; Direksi melihat semua.
 */
class SafetyIncidentPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->employee !== null || SafetyService::seesAll($user);
    }

    public function view(User $user, SafetyIncident $incident): bool
    {
        return SafetyService::scopeVisibleTo(SafetyIncident::query()->whereKey($incident->id), $user)->exists();
    }

    public function create(User $user): bool
    {
        return $user->employee !== null || SafetyService::isOfficer($user);
    }

    public function update(User $user, SafetyIncident $incident): bool
    {
        return SafetyService::isOfficer($user) && $incident->status !== IncidentStatus::Closed;
    }

    public function delete(User $user, SafetyIncident $incident): bool
    {
        return false;
    }

    public function deleteAny(User $user): bool
    {
        return false;
    }
}
