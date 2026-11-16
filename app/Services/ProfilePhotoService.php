<?php

namespace App\Services;

use App\Exceptions\BusinessRuleException;
use App\Models\Employee;
use App\Models\Setting;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Foto profil karyawan: dipotong persegi di tengah, dikecilkan, lalu disimpan sebagai JPG di disk privat supaya ringan dibuka di HP.
 */
class ProfilePhotoService
{
    /**
     * Ukuran sisi foto yang disimpan (piksel). Cukup tajam untuk avatar besar di profil.
     */
    private const SIZE = 480;

    private const DISK = 'local';

    public function maxKilobytes(): int
    {
        return max(1, (int) Setting::get('profile.photo_max_mb')) * 1024;
    }

    /**
     * @throws BusinessRuleException
     */
    public function store(Employee $employee, UploadedFile $file): void
    {
        if ($file->getSize() > $this->maxKilobytes() * 1024) {
            throw new BusinessRuleException('Foto terlalu besar. Maksimal '.Setting::get('profile.photo_max_mb').' MB.');
        }

        $source = @imagecreatefromstring((string) file_get_contents($file->getRealPath()));

        if ($source === false) {
            throw new BusinessRuleException('File ini bukan foto yang bisa dibaca. Gunakan JPG atau PNG.');
        }

        $width = imagesx($source);
        $height = imagesy($source);
        $side = min($width, $height);
        $target = imagecreatetruecolor(self::SIZE, self::SIZE);
        imagefill($target, 0, 0, imagecolorallocate($target, 255, 255, 255));
        imagecopyresampled($target, $source, 0, 0, intdiv($width - $side, 2), intdiv($height - $side, 2), self::SIZE, self::SIZE, $side, $side);

        ob_start();
        imagejpeg($target, null, 82);
        $jpeg = (string) ob_get_clean();

        $path = 'foto-profil/'.$employee->id.'-'.Str::random(12).'.jpg';
        Storage::disk(self::DISK)->put($path, $jpeg);

        $old = $employee->photo_path;
        $employee->forceFill(['photo_path' => $path])->save();

        if ($old !== null) {
            Storage::disk(self::DISK)->delete($old);
        }
    }

    public function remove(Employee $employee): void
    {
        if ($employee->photo_path === null) {
            return;
        }

        Storage::disk(self::DISK)->delete($employee->photo_path);
        $employee->forceFill(['photo_path' => null])->save();
    }

    public function exists(Employee $employee): bool
    {
        return $employee->photo_path !== null && Storage::disk(self::DISK)->exists($employee->photo_path);
    }

    public function absolutePath(Employee $employee): string
    {
        return Storage::disk(self::DISK)->path((string) $employee->photo_path);
    }

    /**
     * Penanda versi foto, ikut di alamat foto supaya HP/browser memuat ulang hanya saat foto diganti.
     */
    public static function version(Employee $employee): ?string
    {
        return $employee->photo_path === null ? null : substr(md5($employee->photo_path), 0, 10);
    }
}
