<?php

namespace App\Policies;

use App\Enums\PositionLevel;
use App\Models\PurchaseRequest;
use App\Models\User;
use App\Services\PurchaseService;

/**
 * HRD/GA, Finance, Direksi, dan GM ke atas melihat semua purchase. Pemohon, atasan, dan penyetuju melihat purchase
 * yang melibatkan mereka; yang boleh melihat tiket perbaikannya juga boleh melihat purchase tiket itu.
 */
class PurchaseRequestPolicy
{
    public static function seesAll(User $user): bool
    {
        return PurchaseService::isProcessor($user) || $user->hasAnyRole([User::ROLE_DIRECTOR, User::ROLE_FINANCE])
            || ($user->employee?->positionLevel()->value ?? -1) >= PositionLevel::GeneralManager->value;
    }

    public function viewAny(User $user): bool
    {
        return $user->employee !== null || self::seesAll($user);
    }

    public function view(User $user, PurchaseRequest $purchase): bool
    {
        return self::seesAll($user)
            || in_array($user->employee?->id, [$purchase->requester_employee_id, $purchase->supervisor_employee_id, $purchase->final_approver_employee_id], true)
            || ($purchase->repairTicket !== null && $user->can('view', $purchase->repairTicket));
    }

    public function create(User $user): bool
    {
        return PurchaseService::canSubmit($user);
    }

    public function update(User $user, PurchaseRequest $purchase): bool
    {
        return false;
    }

    public function delete(User $user, PurchaseRequest $purchase): bool
    {
        return false;
    }

    public function deleteAny(User $user): bool
    {
        return false;
    }
}
