<?php

namespace App\Http\Controllers;

use App\Models\EmployeeDocument;
use App\Models\User;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

class EmployeeDocumentController extends Controller
{
    /**
     * Membuka file dokumen karyawan. Hanya HRD dan karyawan pemilik dokumen.
     */
    public function show(EmployeeDocument $document): StreamedResponse
    {
        /** @var User $user */
        $user = auth()->user();
        abort_unless($user->isHrd() || $user->employee?->is($document->employee), 403);

        return Storage::disk($document->disk)->response($document->path, str_replace(['/', '\\'], '-', $document->original_name));
    }
}
