<?php

namespace App\Policies;

use App\Enums\SurveyStatus;
use App\Models\Survey;
use App\Models\User;
use App\Services\SurveyService;

/**
 * HRD menyusun dan membuka survei; HRD dan Direksi melihat rekap; karyawan hanya melihat survei terbuka untuk departemennya.
 */
class SurveyPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->employee !== null || SurveyService::canSeeResults($user);
    }

    public function view(User $user, Survey $survey): bool
    {
        return SurveyService::canSeeResults($user)
            || ($survey->status === SurveyStatus::Open && app(SurveyService::class)->isTarget($survey, $user->employee));
    }

    public function create(User $user): bool
    {
        return SurveyService::canManage($user);
    }

    public function update(User $user, Survey $survey): bool
    {
        return SurveyService::canManage($user) && $survey->status === SurveyStatus::Draft;
    }

    public function delete(User $user, Survey $survey): bool
    {
        return SurveyService::canManage($user) && $survey->status === SurveyStatus::Draft;
    }

    public function deleteAny(User $user): bool
    {
        return false;
    }
}
