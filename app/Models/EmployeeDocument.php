<?php

namespace App\Models;

use App\Enums\DocumentType;
use Database\Factories\EmployeeDocumentFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Storage;

/**
 * Dokumen karyawan (KTP, KK, NPWP, BPJS, kontrak, ijazah, SIM, sertifikat) yang diunggah HRD.
 * File disimpan di disk privat dan hanya bisa dibuka HRD serta karyawan pemiliknya.
 */
#[Fillable(['employee_id', 'type', 'number', 'issued_on', 'expires_on', 'disk', 'path', 'original_name', 'notes', 'uploaded_by_user_id'])]
class EmployeeDocument extends Model
{
    /** @use HasFactory<EmployeeDocumentFactory> */
    use HasFactory;

    protected static function booted(): void
    {
        static::deleted(fn (EmployeeDocument $document) => Storage::disk($document->disk)->delete($document->path));
    }

    protected function casts(): array
    {
        return [
            'type' => DocumentType::class,
            'issued_on' => 'immutable_date',
            'expires_on' => 'immutable_date',
        ];
    }

    /**
     * @return BelongsTo<Employee, $this>
     */
    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function uploader(): BelongsTo
    {
        return $this->belongsTo(User::class, 'uploaded_by_user_id');
    }
}
