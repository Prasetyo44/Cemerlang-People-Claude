<?php

namespace App\Filament\Pages\Auth;

use App\Exceptions\BusinessRuleException;
use App\Services\EmployeeBiodataService;
use Filament\Actions\Action;
use Filament\Auth\Pages\Register as BaseRegister;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Text;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\ValidationException;
use SensitiveParameter;

/**
 * Daftar akun mandiri. Karyawan cukup tahu NIK dari HRD (sama dengan ID di mesin absen), lalu wajib mengisi biodata.
 */
class Register extends BaseRegister
{
    public function getHeading(): string|Htmlable|null
    {
        return 'Daftar akun karyawan';
    }

    public function getSubheading(): string|Htmlable|null
    {
        return 'Belum tahu NIK? Tanyakan ke HRD. Setelah daftar, isi biodata lalu tunggu verifikasi HRD.';
    }

    public function form(Schema $schema): Schema
    {
        return $schema->components([
            TextInput::make('nik')->label('NIK karyawan')->required()->maxLength(30)->autofocus()
                ->helperText('NIK dari HRD, sama dengan nomor di mesin absen.'),
            TextInput::make('phone')->label('No. HP / WhatsApp')->tel()->required()->minLength(8)->maxLength(30),
            TextInput::make('email')->label('Email (boleh kosong)')->email()->maxLength(255),
            $this->getPasswordFormComponent()->label('Buat kata sandi')->dehydrateStateUsing(fn (#[SensitiveParameter] mixed $state): mixed => $state),
            $this->getPasswordConfirmationFormComponent(),
            Text::make('Setelah daftar Anda bisa masuk dengan NIK dan kata sandi ini, di web maupun aplikasi HP.'),
        ]);
    }

    /**
     * Tombol Buat akun, lalu tombol kembali ke halaman masuk yang jelas terlihat.
     *
     * @return array<Action>
     */
    protected function getFormActions(): array
    {
        return [
            ...parent::getFormActions(),
            Action::make('backToLogin')
                ->label('Sudah punya akun? Masuk')
                ->icon(Heroicon::OutlinedArrowLeft)
                ->color('gray')
                ->outlined()
                ->extraAttributes(['class' => 'cp-back-to-login'])
                ->url(fn (): string => filament()->getLoginUrl()),
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     */
    protected function handleRegistration(#[SensitiveParameter] array $data): Model
    {
        try {
            return app(EmployeeBiodataService::class)->register([
                'nik' => (string) $data['nik'],
                'phone' => (string) $data['phone'],
                'email' => $data['email'] ?? null,
                'password' => (string) $data['password'],
            ]);
        } catch (BusinessRuleException $exception) {
            throw ValidationException::withMessages(['data.nik' => $exception->getMessage()]);
        }
    }
}
