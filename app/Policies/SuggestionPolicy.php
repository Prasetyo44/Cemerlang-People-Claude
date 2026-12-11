<?php

namespace App\Policies;

use App\Models\Suggestion;
use App\Models\User;
use App\Services\SuggestionService;

/**
 * Semua karyawan bisa mengirim saran dan melihat saran atas namanya sendiri. HRD dan Direksi melihat dan menanggapi semua saran.
 * Saran anonim hanya bisa dilacak dengan kodenya.
 */
class SuggestionPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->employee !== null || SuggestionService::canHandle($user);
    }

    public function view(User $user, Suggestion $suggestion): bool
    {
        return SuggestionService::canHandle($user) || ($suggestion->employee_id !== null && $suggestion->employee_id === $user->employee?->id);
    }

    public function create(User $user): bool
    {
        return $user->employee !== null;
    }

    public function update(User $user, Suggestion $suggestion): bool
    {
        return false;
    }

    public function delete(User $user, Suggestion $suggestion): bool
    {
        return false;
    }

    public function deleteAny(User $user): bool
    {
        return false;
    }
}
