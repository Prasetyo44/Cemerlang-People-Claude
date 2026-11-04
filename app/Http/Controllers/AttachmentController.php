<?php

namespace App\Http\Controllers;

use App\Models\Attachment;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

class AttachmentController extends Controller
{
    /**
     * Menampilkan lampiran (misal foto SKD) hanya kepada orang yang boleh melihat pengajuannya.
     */
    public function show(Attachment $attachment): StreamedResponse
    {
        Gate::authorize('view', $attachment->attachable);

        return Storage::disk($attachment->disk)->response($attachment->path, str_replace(['/', '\\'], '-', $attachment->original_name));
    }
}
