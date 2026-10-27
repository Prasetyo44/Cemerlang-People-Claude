<?php

namespace App\Policies;

use App\Models\Attendance;
use App\Models\User;

/**
 * Semua orang melihat absensinya sendiri dan bawahannya; hanya HRD yang mengubah langsung.
 */
class AttendancePolicy
{
    public function viewAny(User $user): bool
    {
        return true;
    }

    public function view(User $user, Attendance $attendance): bool
    {
        return $user->isHrd() || $user->canSeeEmployee($attendance->employee);
    }

    public function create(User $user): bool
    {
        return $user->isHrd();
    }

    public function update(User $user, Attendance $attendance): bool
    {
        return $user->isHrd();
    }

    public function delete(User $user, Attendance $attendance): bool
    {
        return false;
    }

    public function deleteAny(User $user): bool
    {
        return false;
    }
}
