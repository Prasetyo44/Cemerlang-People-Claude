<?php

namespace App\Filament\Resources\Users\Pages;

use App\Filament\Resources\Users\UserResource;
use App\Models\User;
use Filament\Actions\ViewAction;
use Filament\Resources\Pages\EditRecord;

class EditUser extends EditRecord
{
    protected static string $resource = UserResource::class;

    protected function getHeaderActions(): array
    {
        return [
            ViewAction::make(),
        ];
    }

    /** @var list<string> */
    private array $rolesBefore = [];

    protected function beforeSave(): void
    {
        /** @var User $user */
        $user = $this->record;
        $this->rolesBefore = $user->getRoleNames()->all();
    }

    /**
     * Akun yang dinonaktifkan langsung keluar dari aplikasi HP. Perubahan peran dicatat di Riwayat Perubahan.
     */
    protected function afterSave(): void
    {
        /** @var User $user */
        $user = $this->record;
        $user->unsetRelation('roles');
        $user->logRoleChange($this->rolesBefore);

        if (! $user->is_active) {
            $user->tokens()->delete();
        }
    }
}
