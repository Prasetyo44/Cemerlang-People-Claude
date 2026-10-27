<?php

namespace App\Models;

use App\Enums\ApprovalStepStatus;
use Database\Factories\ApprovalStepFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['employee_request_id', 'sort_order', 'label', 'approver_employee_id', 'approver_role', 'status', 'acted_by_user_id', 'acted_at', 'note'])]
class ApprovalStep extends Model
{
    /** @use HasFactory<ApprovalStepFactory> */
    use HasFactory;

    protected function casts(): array
    {
        return [
            'status' => ApprovalStepStatus::class,
            'acted_at' => 'immutable_datetime',
        ];
    }

    /**
     * @return BelongsTo<EmployeeRequest, $this>
     */
    public function employeeRequest(): BelongsTo
    {
        return $this->belongsTo(EmployeeRequest::class);
    }

    /**
     * @return BelongsTo<Employee, $this>
     */
    public function approver(): BelongsTo
    {
        return $this->belongsTo(Employee::class, 'approver_employee_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function actedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'acted_by_user_id');
    }

    public function describeApprover(): string
    {
        return $this->approver?->name ?? ('Peran '.strtoupper((string) $this->approver_role));
    }
}
