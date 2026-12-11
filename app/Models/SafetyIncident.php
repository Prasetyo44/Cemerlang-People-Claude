<?php

namespace App\Models;

use App\Enums\IncidentSeverity;
use App\Enums\IncidentStatus;
use Database\Factories\SafetyIncidentFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphMany;

/**
 * Laporan K3: kecelakaan kerja atau kejadian hampir celaka, beserta foto, penyebab, dan tindakan perbaikan.
 */
#[Fillable(['code', 'occurred_at', 'location', 'department_id', 'employee_id', 'severity', 'description', 'immediate_action', 'root_cause', 'corrective_action', 'lost_days', 'status', 'reported_by_user_id', 'handled_by_user_id', 'closed_at'])]
class SafetyIncident extends Model
{
    /** @use HasFactory<SafetyIncidentFactory> */
    use HasFactory;

    protected function casts(): array
    {
        return [
            'occurred_at' => 'immutable_datetime',
            'severity' => IncidentSeverity::class,
            'status' => IncidentStatus::class,
            'lost_days' => 'integer',
            'closed_at' => 'immutable_datetime',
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
     * Karyawan yang menjadi korban (kosong untuk hampir celaka tanpa korban).
     *
     * @return BelongsTo<Employee, $this>
     */
    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function reporter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reported_by_user_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function handler(): BelongsTo
    {
        return $this->belongsTo(User::class, 'handled_by_user_id');
    }

    /**
     * @return MorphMany<Attachment, $this>
     */
    public function attachments(): MorphMany
    {
        return $this->morphMany(Attachment::class, 'attachable');
    }
}
