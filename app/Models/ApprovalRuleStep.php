<?php

namespace App\Models;

use App\Enums\ApproverType;
use App\Enums\PositionLevel;
use Database\Factories\ApprovalRuleStepFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['approval_rule_id', 'sort_order', 'label', 'approver_type', 'position_level', 'role_name', 'employee_id'])]
class ApprovalRuleStep extends Model
{
    /** @use HasFactory<ApprovalRuleStepFactory> */
    use HasFactory;

    protected function casts(): array
    {
        return [
            'approver_type' => ApproverType::class,
            'position_level' => PositionLevel::class,
        ];
    }

    /**
     * @return BelongsTo<ApprovalRule, $this>
     */
    public function rule(): BelongsTo
    {
        return $this->belongsTo(ApprovalRule::class, 'approval_rule_id');
    }

    /**
     * @return BelongsTo<Employee, $this>
     */
    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }
}
