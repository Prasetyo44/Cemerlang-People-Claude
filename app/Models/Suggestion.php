<?php

namespace App\Models;

use App\Enums\SuggestionCategory;
use App\Enums\SuggestionStatus;
use Database\Factories\SuggestionFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Saran karyawan. employee_id kosong = anonim (pengirim memang tidak disimpan).
 */
#[Fillable(['code', 'category', 'title', 'body', 'employee_id', 'department_id', 'status', 'response', 'responded_by_user_id', 'responded_at', 'submitted_on'])]
class Suggestion extends Model
{
    /** @use HasFactory<SuggestionFactory> */
    use HasFactory;

    protected function casts(): array
    {
        return [
            'category' => SuggestionCategory::class,
            'status' => SuggestionStatus::class,
            'responded_at' => 'immutable_datetime',
            'submitted_on' => 'immutable_date',
        ];
    }

    public function isAnonymous(): bool
    {
        return $this->employee_id === null;
    }

    /**
     * @return BelongsTo<Employee, $this>
     */
    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class)->withTrashed();
    }

    /**
     * @return BelongsTo<Department, $this>
     */
    public function department(): BelongsTo
    {
        return $this->belongsTo(Department::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function responder(): BelongsTo
    {
        return $this->belongsTo(User::class, 'responded_by_user_id');
    }
}
