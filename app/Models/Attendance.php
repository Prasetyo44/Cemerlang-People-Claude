<?php

namespace App\Models;

use App\Enums\AttendanceSource;
use App\Enums\AttendanceStatus;
use App\Services\OvertimeCalculator;
use Database\Factories\AttendanceFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

#[Fillable([
    'employee_id', 'work_date', 'shift_id', 'check_in_at', 'check_out_at', 'check_in_source', 'check_out_source',
    'check_in_latitude', 'check_in_longitude', 'check_out_latitude', 'check_out_longitude',
    'status', 'late_minutes', 'employee_request_id', 'is_locked', 'note',
])]
class Attendance extends Model
{
    /** @use HasFactory<AttendanceFactory> */
    use HasFactory, LogsActivity;

    protected static function booted(): void
    {
        static::saved(function (Attendance $attendance): void {
            if ($attendance->wasChanged(['check_in_at', 'check_out_at']) || $attendance->wasRecentlyCreated) {
                app(OvertimeCalculator::class)->refreshFor($attendance->employee_id, $attendance->work_date);
            }
        });
    }

    protected function casts(): array
    {
        return [
            'work_date' => 'immutable_date',
            'check_in_at' => 'immutable_datetime',
            'check_out_at' => 'immutable_datetime',
            'check_in_source' => AttendanceSource::class,
            'check_out_source' => AttendanceSource::class,
            'check_in_latitude' => 'decimal:7',
            'check_in_longitude' => 'decimal:7',
            'check_out_latitude' => 'decimal:7',
            'check_out_longitude' => 'decimal:7',
            'status' => AttendanceStatus::class,
            'is_locked' => 'boolean',
        ];
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()->logFillable()->logOnlyDirty()->dontSubmitEmptyLogs();
    }

    /**
     * @return BelongsTo<Employee, $this>
     */
    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }

    /**
     * @return BelongsTo<Shift, $this>
     */
    public function shift(): BelongsTo
    {
        return $this->belongsTo(Shift::class);
    }

    /**
     * @return BelongsTo<EmployeeRequest, $this>
     */
    public function employeeRequest(): BelongsTo
    {
        return $this->belongsTo(EmployeeRequest::class);
    }
}
