<?php

namespace App\Policies;

use App\Models\StationeryRequest;
use App\Models\User;

/**
 * Karyawan melihat dan mengajukan bon ATK miliknya; HRD/GA melihat dan melayani semua bon.
 */
class StationeryRequestPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->isHrd() || $user->employee !== null;
    }

    public function view(User $user, StationeryRequest $request): bool
    {
        return $user->isHrd() || $user->employee?->id === $request->employee_id;
    }

    public function create(User $user): bool
    {
        return $user->employee !== null && $user->employee->is_active;
    }

    public function update(User $user, StationeryRequest $request): bool
    {
        return false;
    }

    public function delete(User $user, StationeryRequest $request): bool
    {
        return false;
    }

    public function deleteAny(User $user): bool
    {
        return false;
    }
}
