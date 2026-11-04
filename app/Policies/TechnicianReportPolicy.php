<?php

namespace App\Policies;

use App\Models\TechnicianReport;
use App\Models\User;

/**
 * Laporan teknisi dilihat oleh teknisi itu sendiri, atasannya berjenjang (misalnya Kabag Teknisi), HRD, dan Direksi.
 * Yang boleh mengubah atau menghapus hanya teknisi pembuatnya dan HRD.
 */
class TechnicianReportPolicy
{
    public function viewAny(User $user): bool
    {
        return true;
    }

    public function view(User $user, TechnicianReport $technicianReport): bool
    {
        return $user->isHrd() || $user->hasRole(User::ROLE_DIRECTOR) || $user->canSeeEmployee($technicianReport->employee);
    }

    public function create(User $user): bool
    {
        return $user->employee !== null;
    }

    public function update(User $user, TechnicianReport $technicianReport): bool
    {
        return $user->isHrd() || $user->employee?->id === $technicianReport->employee_id;
    }

    public function delete(User $user, TechnicianReport $technicianReport): bool
    {
        return $this->update($user, $technicianReport);
    }

    public function deleteAny(User $user): bool
    {
        return false;
    }
}
