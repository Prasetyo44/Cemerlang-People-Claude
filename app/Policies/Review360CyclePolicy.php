<?php

namespace App\Policies;

use App\Enums\Review360Status;
use App\Models\Review360Cycle;
use App\Models\User;
use App\Services\Review360Service;

/**
 * HRD menjalankan putaran penilaian 360. Direksi ikut melihat hasilnya (hanya rata-rata kelompok).
 * Karyawan mengisi dan melihat hasilnya di halaman Penilaian 360 Saya, bukan di menu ini.
 */
class Review360CyclePolicy
{
    public function viewAny(User $user): bool
    {
        return Review360Service::seesAllResults($user);
    }

    public function view(User $user, Review360Cycle $cycle): bool
    {
        return Review360Service::seesAllResults($user);
    }

    public function create(User $user): bool
    {
        return Review360Service::canManage($user);
    }

    public function update(User $user, Review360Cycle $cycle): bool
    {
        return Review360Service::canManage($user) && in_array($cycle->status, [Review360Status::Draft, Review360Status::Open], true);
    }

    public function delete(User $user, Review360Cycle $cycle): bool
    {
        return Review360Service::canManage($user) && $cycle->status === Review360Status::Draft;
    }

    public function deleteAny(User $user): bool
    {
        return false;
    }
}
