<?php

namespace App\Filament\Pages\Auth;

use App\Models\Employee;
use App\Models\SecurityGuard;
use Filament\Auth\Pages\Login as BaseLogin;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Component;
use SensitiveParameter;

/**
 * Login web dengan email, NIK karyawan, atau kode petugas security (sama seperti aplikasi HP).
 */
class Login extends BaseLogin
{
    protected function getEmailFormComponent(): Component
    {
        return TextInput::make('email')
            ->label('Email atau NIK')
            ->required()
            ->autocomplete('username')
            ->autofocus();
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    protected function getCredentialsFromFormData(#[SensitiveParameter] array $data): array
    {
        $login = trim((string) $data['email']);

        if (! str_contains($login, '@')) {
            $user = Employee::query()->where('nik', $login)->first()?->user
                ?? SecurityGuard::query()->where('guard_code', $login)->first()?->user;
            $login = $user?->email ?? $login;
        }

        return ['email' => $login, 'password' => $data['password']];
    }
}
