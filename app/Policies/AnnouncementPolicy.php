<?php

namespace App\Policies;

use App\Models\Announcement;
use App\Models\User;

/**
 * Semua orang membaca pengumuman yang tayang untuknya; hanya HRD/IT yang membuat dan mengubah.
 */
class AnnouncementPolicy
{
    public function viewAny(User $user): bool
    {
        return true;
    }

    public function view(User $user, Announcement $announcement): bool
    {
        return $user->isHrd() || ($announcement->isPublished() && ! $announcement->isExpired() && $announcement->isFor($user->employee));
    }

    public function create(User $user): bool
    {
        return $user->isHrd();
    }

    public function update(User $user, Announcement $announcement): bool
    {
        return $user->isHrd();
    }

    public function delete(User $user, Announcement $announcement): bool
    {
        return $user->isHrd();
    }

    public function deleteAny(User $user): bool
    {
        return $user->isHrd();
    }
}
