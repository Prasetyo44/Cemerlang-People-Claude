<?php

namespace App\Filament\Resources\Employees\Pages;

use App\Filament\Resources\Employees\EmployeeResource;
use App\Models\Employee;
use App\Models\User;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ViewRecord;
use Filament\Support\Icons\Heroicon;
use Illuminate\Validation\Rules\Password;

/**
 * @property Employee $record
 */
class ViewEmployee extends ViewRecord
{
    protected static string $resource = EmployeeResource::class;

    protected function getHeaderActions(): array
    {
        return [
            EditAction::make(),
            $this->createAccountAction(),
            $this->resetDeviceAction(),
        ];
    }

    private function createAccountAction(): Action
    {
        return Action::make('createAccount')
            ->label('Buat akun login')
            ->icon(Heroicon::OutlinedUserPlus)
            ->visible(fn (): bool => $this->record->user_id === null && auth()->user()->isHrd())
            ->fillForm(fn (): array => ['email' => $this->record->email, 'roles' => [User::ROLE_EMPLOYEE]])
            ->schema([
                TextInput::make('email')->label('Email login')->email()->required()->unique('users', 'email'),
                TextInput::make('password')->label('Kata sandi awal')->password()->revealable()->required()->rule(Password::min(8)),
                CheckboxList::make('roles')->label('Peran')
                    ->options(fn (): array => auth()->user()->hasRole(User::ROLE_SUPER_ADMIN)
                        ? [User::ROLE_EMPLOYEE => 'Karyawan', User::ROLE_HRD => 'HRD', User::ROLE_DIRECTOR => 'Direksi / GM', User::ROLE_SUPER_ADMIN => 'Tim IT']
                        : [User::ROLE_EMPLOYEE => 'Karyawan'])
                    ->required(),
            ])
            ->action(function (array $data): void {
                $user = User::create(['name' => $this->record->name, 'email' => $data['email'], 'password' => $data['password']]);
                $user->syncRoles($data['roles']);
                $this->record->update(['user_id' => $user->id, 'email' => $this->record->email ?? $data['email']]);

                Notification::make()->title('Akun dibuat. Karyawan bisa login dengan email atau NIK.')->success()->send();
            });
    }

    private function resetDeviceAction(): Action
    {
        return Action::make('resetDevice')
            ->label('Reset HP terdaftar')
            ->icon(Heroicon::OutlinedDevicePhoneMobile)
            ->color('warning')
            ->visible(fn (): bool => $this->record->user?->device !== null && auth()->user()->isHrd())
            ->requiresConfirmation()
            ->modalDescription(fn (): string => 'HP terdaftar saat ini: '.($this->record->user?->device?->device_name ?? 'tidak diketahui').'. Setelah direset, karyawan login ulang dari HP barunya.')
            ->action(function (): void {
                $this->record->user->device()->delete();
                $this->record->user->tokens()->delete();

                Notification::make()->title('HP direset. Karyawan bisa login dari HP baru.')->success()->send();
            });
    }
}
