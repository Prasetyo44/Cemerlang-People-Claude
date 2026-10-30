<?php

namespace App\Policies;

use App\Enums\PositionLevel;
use App\Models\InventoryItem;
use App\Models\User;

/**
 * HRD, Direksi, dan Manager ke atas melihat semua inventaris; karyawan lain hanya inventaris departemennya.
 * Yang mencatat dan mengubah: HRD untuk semua departemen, Kepala ke atas untuk departemennya sendiri.
 */
class InventoryItemPolicy
{
    public static function seesAll(User $user): bool
    {
        return $user->isHrd() || $user->hasRole(User::ROLE_DIRECTOR)
            || ($user->employee?->positionLevel()->value ?? -1) >= PositionLevel::Manager->value;
    }

    public static function managesDepartment(User $user, ?int $departmentId): bool
    {
        if ($user->isHrd()) {
            return true;
        }

        $employee = $user->employee;

        return $employee !== null && $employee->is_active
            && $employee->positionLevel()->value >= PositionLevel::Kepala->value
            && ($departmentId === null || $employee->department_id === $departmentId);
    }

    public function viewAny(User $user): bool
    {
        return self::seesAll($user) || $user->employee !== null;
    }

    public function view(User $user, InventoryItem $item): bool
    {
        return self::seesAll($user) || $user->employee?->department_id === $item->department_id;
    }

    public function create(User $user): bool
    {
        return self::managesDepartment($user, null);
    }

    public function update(User $user, InventoryItem $item): bool
    {
        return self::managesDepartment($user, $item->department_id);
    }

    public function delete(User $user, InventoryItem $item): bool
    {
        return false;
    }

    public function deleteAny(User $user): bool
    {
        return false;
    }
}
