<?php

namespace App\Policies;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;

/**
 * Jenis lembur: HRD boleh mengubah tarif dan keterangan; membuat, menghapus, dan mengubah cara hitung hanya Tim IT.
 */
class OvertimeTypePolicy extends SystemRulePolicy
{
    public function update(User $user, Model $model): bool
    {
        return $user->isHrd();
    }

    /**
     * Bagian yang menentukan cara hitung (nama, cara hitung, satuan, pengali, uang makan, bawaan, aktif).
     */
    public static function canChangeStructure(?User $user): bool
    {
        return $user?->isSystemOwner() ?? false;
    }
}
