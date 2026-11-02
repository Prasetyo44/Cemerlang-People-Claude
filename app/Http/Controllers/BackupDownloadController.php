<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Services\BackupService;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class BackupDownloadController extends Controller
{
    /**
     * Mengunduh file cadangan. Hanya tim IT (super admin), karena isinya data gaji dan data pribadi karyawan.
     */
    public function __invoke(string $name, BackupService $backups): BinaryFileResponse
    {
        /** @var User $user */
        $user = auth()->user();
        abort_unless($user->hasRole(User::ROLE_SUPER_ADMIN), 403);

        $path = $backups->path($name);
        abort_if($path === null, 404);

        activity()->causedBy($user)->withProperties(['file' => $name])->log('Mengunduh cadangan data');

        return response()->download($path, $name);
    }
}
