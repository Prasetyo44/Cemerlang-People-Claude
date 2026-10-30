<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Role;

class RoleSeeder extends Seeder
{
    /**
     * Peran dasar. Atasan bukan peran: siapa pun yang menjadi atasan otomatis bisa menyetujui bawahannya.
     */
    public function run(): void
    {
        foreach ([User::ROLE_SUPER_ADMIN, User::ROLE_HRD, User::ROLE_DIRECTOR, User::ROLE_FINANCE, User::ROLE_MAINTENANCE, User::ROLE_SECURITY, User::ROLE_EMPLOYEE] as $role) {
            Role::findOrCreate($role, 'web');
        }
    }
}
