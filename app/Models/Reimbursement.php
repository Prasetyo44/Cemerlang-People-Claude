<?php

namespace App\Models;

use App\Contracts\Approvable;
use App\Enums\ApprovalStepStatus;
use App\Enums\PaymentStatus;
use App\Enums\RequestKind;
use App\Enums\RequestStatus;
use App\Filament\Resources\Reimbursements\ReimbursementResource;
use App\Services\ReimbursementService;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

/**
 * Pengajuan penggantian biaya dengan banyak nota. Disetujui Atasan lalu GM/Direksi, kemudian dicairkan Finance.
 */
#[Fillable([
    'code', 'employee_id', 'purpose', 'total_amount', 'status', 'payment_status', 'paid_on', 'payment_method',
    'payment_reference', 'paid_by_user_id', 'created_by_user_id', 'decided_at',
])]
class Reimbursement extends Model implements Approvable
{
    use LogsActivity, SoftDeletes;

    protected function casts(): array
    {
        return [
            'total_amount' => 'integer',
            'status' => RequestStatus::class,
            'payment_status' => PaymentStatus::class,
            'paid_on' => 'immutable_date',
            'decided_at' => 'immutable_datetime',
        ];
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()->logOnly(['status', 'payment_status', 'total_amount', 'paid_on', 'payment_reference'])->logOnlyDirty()->dontSubmitEmptyLogs();
    }

    /**
     * @return BelongsTo<Employee, $this>
     */
    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }

    /**
     * @return HasMany<ReimbursementItem, $this>
     */
    public function items(): HasMany
    {
        return $this->hasMany(ReimbursementItem::class)->orderBy('expense_date');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function paidBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'paid_by_user_id');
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
        return RequestKind::Reimbursement;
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
        return $this->purpose.' · Rp'.number_format($this->total_amount, 0, ',', '.').' · '.$this->items()->count().' nota';
    }

    public function approvalUrl(): string
    {
        return ReimbursementResource::getUrl('view', ['record' => $this]);
    }

    public function approvalHandler(): string
    {
        return ReimbursementService::class;
    }
}
