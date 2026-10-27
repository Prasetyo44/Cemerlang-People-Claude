<?php

namespace App\Models;

use App\Enums\OvertimeResult;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Satu karyawan dalam SPL beserta hasil hitung lembur dari absensi aktualnya.
 */
#[Fillable([
    'overtime_request_id', 'employee_id', 'regular_start_at', 'regular_end_at', 'actual_minutes', 'paid_hours', 'multiplier',
    'meal_allowance', 'calculation_note', 'result', 'result_note', 'follow_up', 'result_by_user_id', 'result_at',
])]
class OvertimeParticipant extends Model
{
    protected function casts(): array
    {
        return [
            'regular_start_at' => 'immutable_datetime',
            'regular_end_at' => 'immutable_datetime',
            'actual_minutes' => 'integer',
            'paid_hours' => 'integer',
            'multiplier' => 'float',
            'meal_allowance' => 'integer',
            'result' => OvertimeResult::class,
            'result_at' => 'immutable_datetime',
        ];
    }

    /**
     * @return BelongsTo<OvertimeRequest, $this>
     */
    public function overtimeRequest(): BelongsTo
    {
        return $this->belongsTo(OvertimeRequest::class);
    }

    /**
     * @return BelongsTo<Employee, $this>
     */
    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function resultBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'result_by_user_id');
    }
}
