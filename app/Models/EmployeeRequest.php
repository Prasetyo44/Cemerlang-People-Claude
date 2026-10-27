<?php

namespace App\Models;

use App\Enums\ApprovalStepStatus;
use App\Enums\RequestKind;
use App\Enums\RequestStatus;
use Database\Factories\EmployeeRequestFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

/**
 * Satu pengajuan karyawan (cuti, izin, sakit, dinas luar, koreksi absensi) beserta tahapan approval-nya.
 */
#[Fillable(['code', 'employee_id', 'kind', 'leave_type_id', 'start_date', 'end_date', 'days', 'reason', 'status', 'created_by_user_id', 'decided_at'])]
class EmployeeRequest extends Model
{
    /** @use HasFactory<EmployeeRequestFactory> */
    use HasFactory, LogsActivity, SoftDeletes;

    protected function casts(): array
    {
        return [
            'kind' => RequestKind::class,
            'status' => RequestStatus::class,
            'start_date' => 'immutable_date',
            'end_date' => 'immutable_date',
            'days' => 'float',
            'decided_at' => 'immutable_datetime',
        ];
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()->logOnly(['status', 'start_date', 'end_date', 'days'])->logOnlyDirty()->dontSubmitEmptyLogs();
    }

    /**
     * @return BelongsTo<Employee, $this>
     */
    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }

    /**
     * @return BelongsTo<LeaveType, $this>
     */
    public function leaveType(): BelongsTo
    {
        return $this->belongsTo(LeaveType::class);
    }

    /**
     * @return HasMany<ApprovalStep, $this>
     */
    public function approvalSteps(): HasMany
    {
        return $this->hasMany(ApprovalStep::class)->orderBy('sort_order');
    }

    /**
     * @return HasOne<AttendanceCorrection, $this>
     */
    public function attendanceCorrection(): HasOne
    {
        return $this->hasOne(AttendanceCorrection::class);
    }

    /**
     * @return MorphMany<Attachment, $this>
     */
    public function attachments(): MorphMany
    {
        return $this->morphMany(Attachment::class, 'attachable');
    }

    public function currentStep(): ?ApprovalStep
    {
        return $this->approvalSteps->firstWhere('status', ApprovalStepStatus::Pending);
    }
}
