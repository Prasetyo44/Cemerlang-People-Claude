<?php

namespace App\Policies;

use App\Enums\PositionLevel;
use App\Models\RepairTicket;
use App\Models\User;
use App\Services\RepairTicketService;

/**
 * Teknisi Maintenance, HRD/GA, Direksi, dan Manager ke atas melihat semua tiket. Kepala melihat tiket departemennya,
 * pemohon dan PIC melihat tiket yang melibatkan mereka.
 */
class RepairTicketPolicy
{
    public static function seesAll(User $user): bool
    {
        return RepairTicketService::isHandler($user) || $user->isHrd() || $user->hasRole(User::ROLE_DIRECTOR)
            || ($user->employee?->positionLevel()->value ?? -1) >= PositionLevel::Manager->value;
    }

    public static function seesDepartment(User $user): bool
    {
        return ($user->employee?->positionLevel()->value ?? -1) >= PositionLevel::Kepala->value;
    }

    public function viewAny(User $user): bool
    {
        return $user->employee !== null || self::seesAll($user);
    }

    public function view(User $user, RepairTicket $ticket): bool
    {
        $employee = $user->employee;

        return self::seesAll($user)
            || in_array($employee?->id, [$ticket->requester_employee_id, $ticket->pic_employee_id], true)
            || (self::seesDepartment($user) && $employee?->department_id === $ticket->department_id);
    }

    public function create(User $user): bool
    {
        return RepairTicketService::canSubmit($user);
    }

    public function update(User $user, RepairTicket $ticket): bool
    {
        return false;
    }

    public function delete(User $user, RepairTicket $ticket): bool
    {
        return false;
    }

    public function deleteAny(User $user): bool
    {
        return false;
    }
}
