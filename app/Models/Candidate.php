<?php

namespace App\Models;

use App\Enums\CandidateStage;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphMany;

/**
 * Kandidat rekrutmen, dicatat HRD atau melamar sendiri lewat halaman karir. Data pribadi pelamar, jadi hanya HRD yang bisa melihatnya.
 */
#[Fillable([
    'name', 'email', 'phone', 'birth_date', 'last_education', 'school_major', 'address', 'experience', 'position_applied',
    'department_id', 'job_vacancy_id', 'source', 'applied_on', 'stage', 'interview_at', 'interviewer', 'planned_join_date',
    'rejection_reason', 'notes', 'employee_id', 'created_by_user_id', 'submitted_ip',
])]
class Candidate extends Model
{
    /**
     * @var array<string, mixed>
     */
    protected $attributes = [
        'stage' => 'lamaran',
    ];

    protected function casts(): array
    {
        return [
            'stage' => CandidateStage::class,
            'applied_on' => 'immutable_date',
            'birth_date' => 'immutable_date',
            'interview_at' => 'immutable_datetime',
            'planned_join_date' => 'immutable_date',
        ];
    }

    /**
     * @return BelongsTo<Department, $this>
     */
    public function department(): BelongsTo
    {
        return $this->belongsTo(Department::class);
    }

    /**
     * @return BelongsTo<JobVacancy, $this>
     */
    public function vacancy(): BelongsTo
    {
        return $this->belongsTo(JobVacancy::class, 'job_vacancy_id');
    }

    /**
     * @return HasMany<CandidateAssessment, $this>
     */
    public function assessments(): HasMany
    {
        return $this->hasMany(CandidateAssessment::class)->orderBy('scheduled_at');
    }

    /**
     * Jadwal tes/wawancara terdekat yang belum diisi hasilnya.
     */
    public function pendingAssessment(): ?CandidateAssessment
    {
        return $this->assessments->first(fn (CandidateAssessment $assessment): bool => ! $assessment->hasResult());
    }

    /**
     * Nomor HP dalam format WhatsApp internasional (0812… menjadi 62812…).
     */
    public function whatsappNumber(): ?string
    {
        $digits = preg_replace('/\D/', '', (string) $this->phone);

        if ($digits === '' || $digits === null) {
            return null;
        }

        return str_starts_with($digits, '0') ? '62'.substr($digits, 1) : $digits;
    }

    /**
     * @return BelongsTo<Employee, $this>
     */
    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }

    /**
     * @return HasMany<CandidateEvent, $this>
     */
    public function events(): HasMany
    {
        return $this->hasMany(CandidateEvent::class)->latest('id');
    }

    /**
     * @return MorphMany<Attachment, $this>
     */
    public function attachments(): MorphMany
    {
        return $this->morphMany(Attachment::class, 'attachable');
    }
}
