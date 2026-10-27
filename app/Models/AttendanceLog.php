<?php

namespace App\Models;

use App\Enums\AttendanceSource;
use Database\Factories\AttendanceLogFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Catatan scan mentah dari mesin atau tap GPS. Tidak pernah diubah, hanya ditambah.
 */
#[Fillable([
    'employee_id', 'attendance_machine_id', 'source', 'machine_pin', 'scanned_at', 'punch_code',
    'latitude', 'longitude', 'accuracy_m', 'device_id',
])]
class AttendanceLog extends Model
{
    /** @use HasFactory<AttendanceLogFactory> */
    use HasFactory;

    protected function casts(): array
    {
        return [
            'source' => AttendanceSource::class,
            'scanned_at' => 'immutable_datetime',
            'latitude' => 'decimal:7',
            'longitude' => 'decimal:7',
        ];
    }

    /**
     * @return BelongsTo<Employee, $this>
     */
    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }

    /**
     * @return BelongsTo<AttendanceMachine, $this>
     */
    public function machine(): BelongsTo
    {
        return $this->belongsTo(AttendanceMachine::class, 'attendance_machine_id');
    }
}
