<?php

namespace App\Models;

use App\Enums\CandidateStage;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphMany;

/**
 * Kandidat rekrutmen. Data pribadi pelamar, jadi hanya HRD yang bisa melihatnya.
 */
#[Fillable([
    'name', 'email', 'phone', 'position_applied', 'department_id', 'source', 'applied_on', 'stage', 'interview_at',
    'interviewer', 'planned_join_date', 'rejection_reason', 'notes', 'employee_id', 'created_by_user_id',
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
