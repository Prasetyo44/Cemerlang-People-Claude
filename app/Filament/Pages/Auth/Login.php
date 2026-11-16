<?php

namespace App\Filament\Pages\Auth;

use App\Models\Employee;
use App\Models\SecurityGuard;
use Filament\Actions\Action;
use Filament\Auth\Pages\Login as BaseLogin;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Actions;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Components\Flex;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Illuminate\Contracts\Support\Htmlable;
use SensitiveParameter;

/**
 * Login web dengan email, NIK karyawan, atau kode petugas security (sama seperti aplikasi HP).
 */
class Login extends BaseLogin
{
    /**
     * Ajakan daftar dipindah ke samping "Ingat saya" supaya lebih terlihat (lihat form()).
     */
    public function getSubheading(): string|Htmlable|null
    {
        return null;
    }

    public function form(Schema $schema): Schema
    {
        return $schema->components([
            $this->getEmailFormComponent(),
            $this->getPasswordFormComponent(),
            Flex::make([
                $this->getRememberFormComponent(),
                Actions::make([
                    Action::make('openRegistration')
                        ->label('Daftar akun baru')
                        ->icon(Heroicon::OutlinedUserPlus)
                        ->link()
                        ->extraAttributes(['class' => 'cp-register-link'])
                        ->url(fn (): ?string => filament()->getRegistrationUrl()),
                ])->alignEnd()->grow(false),
            ])->verticallyAlignCenter(),
        ]);
    }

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
