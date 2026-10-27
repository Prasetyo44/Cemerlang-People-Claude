<?php

namespace App\Models;

use App\Enums\PositionLevel;
use App\Enums\RequestKind;
use Database\Factories\ApprovalRuleFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

/**
 * Aturan alur approval yang diatur HRD/IT dari panel. Aturan paling spesifik yang cocok dipakai.
 */
#[Fillable(['name', 'request_kind', 'department_id', 'min_position_level', 'max_position_level', 'priority', 'is_active'])]
class ApprovalRule extends Model
{
    /** @use HasFactory<ApprovalRuleFactory> */
    use HasFactory, LogsActivity;

    protected function casts(): array
    {
        return [
            'request_kind' => RequestKind::class,
            'min_position_level' => PositionLevel::class,
            'max_position_level' => PositionLevel::class,
            'is_active' => 'boolean',
        ];
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()->logFillable()->logOnlyDirty()->dontSubmitEmptyLogs();
    }

    /**
     * @return BelongsTo<Department, $this>
     */
    public function department(): BelongsTo
    {
        return $this->belongsTo(Department::class);
    }

    /**
     * @return HasMany<ApprovalRuleStep, $this>
     */
    public function steps(): HasMany
    {
        return $this->hasMany(ApprovalRuleStep::class)->orderBy('sort_order');
    }

    public function matches(Employee $employee): bool
    {
        $level = $employee->positionLevel()->value;

        if ($this->min_position_level !== null && $level < $this->min_position_level->value) {
            return false;
        }

        if ($this->max_position_level !== null && $level > $this->max_position_level->value) {
            return false;
        }

        return $this->department_id === null
            || in_array($this->department_id, $employee->department?->lineageIds() ?? [], true);
    }
}
