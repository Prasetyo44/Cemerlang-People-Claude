<?php

namespace App\Policies;

use App\Enums\PerformanceReviewStatus;
use App\Models\PerformanceReview;
use App\Models\User;
use App\Services\PerformanceReviewService;

/**
 * HRD dan Direksi melihat semua penilaian. Atasan melihat penilaian bawahannya (termasuk draf).
 * Karyawan hanya melihat penilaiannya sendiri setelah terbit.
 */
class PerformanceReviewPolicy
{
    public static function seesAll(User $user): bool
    {
        return $user->isHrd() || $user->hasRole(User::ROLE_DIRECTOR);
    }

    public function viewAny(User $user): bool
    {
        return $user->employee !== null || self::seesAll($user);
    }

    public function view(User $user, PerformanceReview $review): bool
    {
        if ($user->employee?->id === $review->employee_id) {
            return $review->status === PerformanceReviewStatus::Published;
        }

        return self::seesAll($user) || PerformanceReviewService::canReview($user, $review->employee);
    }

    public function create(User $user): bool
    {
        return $user->isHrd() || ($user->employee?->subordinates()->exists() ?? false);
    }

    public function update(User $user, PerformanceReview $review): bool
    {
        return false;
    }

    public function delete(User $user, PerformanceReview $review): bool
    {
        return $review->status === PerformanceReviewStatus::Draft && PerformanceReviewService::canReview($user, $review->employee);
    }

    public function deleteAny(User $user): bool
    {
        return false;
    }
}
