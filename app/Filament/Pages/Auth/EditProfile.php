<?php

namespace App\Filament\Pages\Auth;

use App\Models\User;
use App\Services\ProfilePhotoService;
use Filament\Auth\Pages\EditProfile as BaseEditProfile;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\UploadedFile;
use SensitiveParameter;

/**
 * Profil web: selain nama, email, dan kata sandi, karyawan bisa memasang foto profil sendiri.
 */
class EditProfile extends BaseEditProfile
{
    public function form(Schema $schema): Schema
    {
        return $schema->components([
            FileUpload::make('photo')
                ->label('Foto profil')
                ->avatar()
                ->image()
                ->storeFiles(false)
                ->maxSize(fn (ProfilePhotoService $photos): int => $photos->maxKilobytes())
                ->helperText('Foto wajah yang jelas. Dipotong persegi otomatis. Kosongkan bila tidak ingin mengganti.')
                ->visible(fn (): bool => $this->profileUser()->employee !== null),
            Toggle::make('remove_photo')
                ->label('Hapus foto sekarang (kembali ke inisial nama)')
                ->visible(fn (Get $get): bool => $this->profileUser()->employee?->photo_path !== null && blank($get('photo'))),
            $this->getNameFormComponent(),
            $this->getEmailFormComponent(),
            $this->getPasswordFormComponent(),
            $this->getPasswordConfirmationFormComponent(),
            $this->getCurrentPasswordFormComponent(),
        ]);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    protected function handleRecordUpdate(Model $record, #[SensitiveParameter] array $data): Model
    {
        $photo = collect(is_array($data['photo'] ?? null) ? $data['photo'] : [$data['photo'] ?? null])
            ->first(fn (mixed $file): bool => $file instanceof UploadedFile);
        $removePhoto = (bool) ($data['remove_photo'] ?? false);
        unset($data['photo'], $data['remove_photo']);

        $record = parent::handleRecordUpdate($record, $data);
        $employee = $this->profileUser()->employee;

        if ($employee !== null && $photo !== null) {
            app(ProfilePhotoService::class)->store($employee, $photo);
        } elseif ($employee !== null && $removePhoto) {
            app(ProfilePhotoService::class)->remove($employee);
        }

        return $record;
    }

    protected function afterSave(): void
    {
        $this->data['photo'] = null;
        $this->data['remove_photo'] = false;
    }

    private function profileUser(): User
    {
        /** @var User */
        return $this->getUser();
    }
}
