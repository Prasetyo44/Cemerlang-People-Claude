<?php

namespace App\Models;

use App\Contracts\Approvable;
use App\Enums\ApprovalStepStatus;
use App\Enums\OvertimeTiming;
use App\Enums\RequestKind;
use App\Enums\RequestStatus;
use App\Filament\Resources\OvertimeRequests\OvertimeRequestResource;
use App\Services\OvertimeService;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

/**
 * Surat Perintah Lembur (SPL) kolektif yang diajukan kepala bagian untuk satu atau beberapa karyawan.
 */
#[Fillable([
    'code', 'requester_employee_id', 'department_id', 'overtime_type_id', 'work_date', 'timing', 'start_at', 'end_at', 'break_minutes',
    'work_description', 'location', 'status', 'created_by_user_id', 'decided_at',
])]
class OvertimeRequest extends Model implements Approvable
{
    use LogsActivity, SoftDeletes;

    protected function casts(): array
    {
        return [
            'work_date' => 'immutable_date',
            'timing' => OvertimeTiming::class,
            'start_at' => 'immutable_datetime',
            'end_at' => 'immutable_datetime',
            'break_minutes' => 'integer',
            'status' => RequestStatus::class,
            'decided_at' => 'immutable_datetime',
        ];
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()->logOnly(['status', 'start_at', 'end_at'])->logOnlyDirty()->dontSubmitEmptyLogs();
    }

    /**
     * @return BelongsTo<Employee, $this>
     */
    public function requester(): BelongsTo
    {
        return $this->belongsTo(Employee::class, 'requester_employee_id');
    }

    /**
     * @return BelongsTo<Department, $this>
     */
    public function department(): BelongsTo
    {
        return $this->belongsTo(Department::class);
    }

    /**
     * @return HasMany<OvertimeParticipant, $this>
     */
    public function participants(): HasMany
    {
        return $this->hasMany(OvertimeParticipant::class);
    }

    /**
     * @return MorphMany<ApprovalStep, $this>
     */
    public function approvalSteps(): MorphMany
    {
        return $this->morphMany(ApprovalStep::class, 'approvable')->orderBy('sort_order');
    }

    public function currentStep(): ?ApprovalStep
    {
        return $this->approvalSteps->firstWhere('status', ApprovalStepStatus::Pending);
    }

    public function approvalKind(): RequestKind
    {
        return RequestKind::Overtime;
    }

    public function approvalRequester(): Employee
    {
        return $this->requester;
    }

    public function approvalExcludedEmployeeIds(): array
    {
        return array_values(array_unique([$this->requester_employee_id, ...$this->participants()->pluck('employee_id')->all()]));
    }

    public function approvalSummary(): string
    {
        $count = $this->participants()->count();

        return "{$this->work_date->translatedFormat('d M Y')} {$this->start_at->format('H:i')}-{$this->end_at->format('H:i')} · {$count} orang · {$this->work_description}";
    }

    public function approvalUrl(): string
    {
        return OvertimeRequestResource::getUrl('view', ['record' => $this]);
    }

    public function approvalHandler(): string
    {
        return OvertimeService::class;
    }

    public function durationMinutes(): int
    {
        return (int) $this->start_at->diffInMinutes($this->end_at) - $this->break_minutes;
    }

    /**
     * @return BelongsTo<OvertimeType, $this>
     */
    public function overtimeType(): BelongsTo
    {
        return $this->belongsTo(OvertimeType::class);
    }

    /**
     * Jenis lembur SPL ini; SPL tanpa jenis dihitung sebagai jenis bawaan (Lembur Biasa).
     */
    public function effectiveType(): ?OvertimeType
    {
        return $this->overtimeType ?? OvertimeType::default();
    }
}
