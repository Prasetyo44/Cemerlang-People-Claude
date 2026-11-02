<?php

namespace App\Policies;

use App\Models\HrLetter;
use App\Models\User;

/**
 * HRD menerbitkan dan melihat semua surat. Karyawan melihat surat miliknya sendiri.
 */
class HrLetterPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->isHrd() || $user->employee !== null;
    }

    public function view(User $user, HrLetter $letter): bool
    {
        return $user->isHrd() || $letter->employee_id === $user->employee?->id;
    }

    public function create(User $user): bool
    {
        return $user->isHrd();
    }

    public function update(User $user, HrLetter $letter): bool
    {
        return false;
    }

    public function delete(User $user, HrLetter $letter): bool
    {
        return false;
    }

    public function deleteAny(User $user): bool
    {
        return false;
    }
}
