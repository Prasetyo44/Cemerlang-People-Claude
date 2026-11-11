<?php

namespace App\Http\Controllers;

use App\Models\Employee;
use App\Services\ProfilePhotoService;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class ProfilePhotoController extends Controller
{
    /**
     * Foto profil untuk avatar di web. Semua pengguna yang login boleh melihat foto rekan kerja (misalnya di kotak approval).
     */
    public function show(Employee $employee, ProfilePhotoService $photos): BinaryFileResponse
    {
        abort_unless($photos->exists($employee), 404);

        return response()->file($photos->absolutePath($employee), [
            'Content-Type' => 'image/jpeg',
            'Cache-Control' => 'private, max-age=604800',
        ]);
    }
}
