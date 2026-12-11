<?php

namespace App\Policies;

use App\Enums\TrainingStatus;
use App\Models\Training;
use App\Models\User;
use App\Services\TrainingService;

/**
 * HRD mengatur pelatihan. Direksi melihat semua; Kepala ke atas melihat pelatihan yang diikuti timnya.
 * Karyawan melihat pelatihannya sendiri di HP (menu Pelatihan Saya).
 */
class TrainingPolicy
{
    public function viewAny(User $user): bool
    {
        return TrainingService::canView($user);
    }

    public function view(User $user, Training $training): bool
    {
        return TrainingService::scopeVisibleTo(Training::query()->whereKey($training->id), $user)->exists()
            && TrainingService::canView($user);
    }

    public function create(User $user): bool
    {
        return TrainingService::canManage($user);
    }

    public function update(User $user, Training $training): bool
    {
        return TrainingService::canManage($user) && $training->status === TrainingStatus::Planned;
    }

    public function delete(User $user, Training $training): bool
    {
        return TrainingService::canManage($user) && $training->status === TrainingStatus::Planned && ! $training->participants()->exists();
    }

    public function deleteAny(User $user): bool
    {
        return false;
    }
}
