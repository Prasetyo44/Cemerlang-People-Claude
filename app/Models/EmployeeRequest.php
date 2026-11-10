<?php

namespace App\Models;

use App\Contracts\Approvable;
use App\Enums\ApprovalStepStatus;
use App\Enums\RequestKind;
use App\Enums\RequestStatus;
use App\Filament\Resources\EmployeeRequests\EmployeeRequestResource;
use App\Services\EmployeeRequestService;
use Database\Factories\EmployeeRequestFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

/**
 * Satu pengajuan karyawan (cuti, izin, sakit, dinas luar, koreksi absensi) beserta tahapan approval-nya.
 */
#[Fillable([
    'code', 'employee_id', 'kind', 'leave_type_id', 'collective_leave_id', 'start_date', 'end_date', 'days', 'reason', 'status', 'created_by_user_id', 'decided_at',
    'daily_worker_paid', 'daily_worker_pay_note', 'daily_worker_pay_decided_by_user_id', 'daily_worker_pay_decided_at',
])]
class EmployeeRequest extends Model implements Approvable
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
            'daily_worker_paid' => 'boolean',
            'daily_worker_pay_decided_at' => 'immutable_datetime',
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
     * @return BelongsTo<CollectiveLeave, $this>
     */
    public function collectiveLeave(): BelongsTo
    {
        return $this->belongsTo(CollectiveLeave::class);
    }

    /**
     * @return BelongsTo<LeaveType, $this>
     */
    public function leaveType(): BelongsTo
    {
        return $this->belongsTo(LeaveType::class);
    }

    /**
     * @return MorphMany<ApprovalStep, $this>
     */
    public function approvalSteps(): MorphMany
    {
        return $this->morphMany(ApprovalStep::class, 'approvable')->orderBy('sort_order');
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

    public function approvalKind(): RequestKind
    {
        return $this->kind;
    }

    public function approvalRequester(): Employee
    {
        return $this->employee;
    }

    public function approvalExcludedEmployeeIds(): array
    {
        return [$this->employee_id];
    }

    public function approvalSummary(): string
    {
        $period = $this->start_date->equalTo($this->end_date)
            ? $this->start_date->translatedFormat('d M Y')
            : $this->start_date->translatedFormat('d M').' - '.$this->end_date->translatedFormat('d M Y');

        return collect([$this->leaveType?->name ?? $this->kind->getLabel(), $period, $this->days > 0 ? rtrim(rtrim((string) $this->days, '0'), '.').' hari' : null, $this->reason])
            ->filter()
            ->implode(' · ');
    }

    public function approvalUrl(): string
    {
        return EmployeeRequestResource::getUrl('view', ['record' => $this]);
    }

    public function approvalHandler(): string
    {
        return EmployeeRequestService::class;
    }
}
