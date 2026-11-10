<?php

namespace App\Policies;

use App\Models\DepartmentKpi;
use App\Models\User;
use App\Services\DepartmentPerformance;

/**
 * Daftar KPI departemen diatur Direksi atau Tim IT. Kepala departemen hanya mengisi realisasi di halaman Laporan Departemen.
 */
class DepartmentKpiPolicy
{
    public function viewAny(User $user): bool
    {
        return DepartmentPerformance::canManageTargets($user);
    }

    public function view(User $user, DepartmentKpi $kpi): bool
    {
        return DepartmentPerformance::canManageTargets($user);
    }

    public function create(User $user): bool
    {
        return DepartmentPerformance::canManageTargets($user);
    }

    public function update(User $user, DepartmentKpi $kpi): bool
    {
        return DepartmentPerformance::canManageTargets($user);
    }

    public function delete(User $user, DepartmentKpi $kpi): bool
    {
        return DepartmentPerformance::canManageTargets($user);
    }

    public function deleteAny(User $user): bool
    {
        return DepartmentPerformance::canManageTargets($user);
    }
}
