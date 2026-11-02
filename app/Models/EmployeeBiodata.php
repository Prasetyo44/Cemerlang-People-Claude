<?php

namespace App\Models;

use App\Enums\BiodataStatus;
use Database\Factories\EmployeeBiodataFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Database\Eloquent\Relations\MorphOne;

/**
 * Biodata pribadi karyawan (KTP, alamat, keluarga, kontak darurat, rekening). Diisi karyawan, diverifikasi HRD.
 */
class EmployeeBiodata extends Model
{
    /** @use HasFactory<EmployeeBiodataFactory> */
    use HasFactory;

    protected $table = 'employee_biodata';

    public const RELIGIONS = ['islam' => 'Islam', 'kristen' => 'Kristen', 'katolik' => 'Katolik', 'hindu' => 'Hindu', 'buddha' => 'Buddha', 'konghucu' => 'Konghucu', 'lainnya' => 'Lainnya'];

    public const MARITAL_STATUSES = ['belum_menikah' => 'Belum menikah', 'menikah' => 'Menikah', 'cerai_hidup' => 'Cerai hidup', 'cerai_mati' => 'Cerai mati'];

    public const EDUCATIONS = ['sd' => 'SD', 'smp' => 'SMP', 'sma' => 'SMA / SMK', 'd3' => 'D3', 's1' => 'S1 / D4', 's2' => 'S2', 's3' => 'S3'];

    public const BLOOD_TYPES = ['A' => 'A', 'B' => 'B', 'AB' => 'AB', 'O' => 'O'];

    public const GENDERS = ['L' => 'Laki-laki', 'P' => 'Perempuan'];

    public const KTP_PHOTO_NAME = 'Foto KTP';

    protected $fillable = [
        'employee_id', 'status', 'ktp_number', 'birth_place', 'religion', 'marital_status', 'children_count', 'blood_type', 'last_education',
        'ktp_address', 'domicile_address', 'emergency_name', 'emergency_relation', 'emergency_phone',
        'bank_account_number', 'bank_account_name', 'npwp', 'bpjs_health_number', 'bpjs_employment_number',
        'submitted_at', 'verified_at', 'verified_by_user_id', 'review_note',
    ];

    protected function casts(): array
    {
        return [
            'status' => BiodataStatus::class,
            'children_count' => 'integer',
            'submitted_at' => 'immutable_datetime',
            'verified_at' => 'immutable_datetime',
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
    public function verifiedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'verified_by_user_id');
    }

    /**
     * @return MorphMany<Attachment, $this>
     */
    public function attachments(): MorphMany
    {
        return $this->morphMany(Attachment::class, 'attachable');
    }

    /**
     * @return MorphOne<Attachment, $this>
     */
    public function ktpPhoto(): MorphOne
    {
        return $this->morphOne(Attachment::class, 'attachable')->latestOfMany();
    }
}
