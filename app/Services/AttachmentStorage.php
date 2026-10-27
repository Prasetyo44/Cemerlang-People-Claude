<?php

namespace App\Services;

use App\Models\Attachment;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\UploadedFile;

/**
 * Menyimpan lampiran (foto SKD, nota, foto kunjungan) di disk privat. File hanya dibuka lewat route lampiran yang memeriksa hak akses.
 */
class AttachmentStorage
{
    public function store(Model $attachable, UploadedFile $file, User $actor): Attachment
    {
        /** @var Attachment */
        return $attachable->attachments()->create([
            'disk' => 'local',
            'path' => $file->store('lampiran/'.now()->format('Y/m'), 'local'),
            'original_name' => $file->getClientOriginalName(),
            'mime_type' => (string) $file->getMimeType(),
            'size_bytes' => (int) $file->getSize(),
            'uploaded_by_user_id' => $actor->id,
        ]);
    }
}
