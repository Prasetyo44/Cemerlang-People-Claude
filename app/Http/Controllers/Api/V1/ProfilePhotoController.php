<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Services\ProfilePhotoService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * Foto profil karyawan sendiri dari aplikasi HP: lihat, ganti, dan hapus.
 */
class ProfilePhotoController extends Controller
{
    public function show(Request $request, ProfilePhotoService $photos): BinaryFileResponse
    {
        $employee = $request->user()->employee;
        abort_unless($photos->exists($employee), 404);

        return response()->file($photos->absolutePath($employee), ['Content-Type' => 'image/jpeg', 'Cache-Control' => 'private, max-age=604800']);
    }

    public function store(Request $request, ProfilePhotoService $photos): JsonResponse
    {
        $request->validate(
            ['photo' => ['required', 'image', 'max:'.$photos->maxKilobytes()]],
            ['photo.max' => 'Foto terlalu besar. Maksimal '.intdiv($photos->maxKilobytes(), 1024).' MB.'],
            ['photo' => 'foto'],
        );

        $employee = $request->user()->employee;
        $photos->store($employee, $request->file('photo'));

        return response()->json(['message' => 'Foto profil diperbarui.', 'photo_version' => ProfilePhotoService::version($employee)]);
    }

    public function destroy(Request $request, ProfilePhotoService $photos): JsonResponse
    {
        $photos->remove($request->user()->employee);

        return response()->json(['message' => 'Foto profil dihapus.', 'photo_version' => null]);
    }
}
