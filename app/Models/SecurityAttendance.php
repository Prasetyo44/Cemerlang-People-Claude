<?php

namespace App\Models;

use App\Enums\AttendanceSource;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Satu giliran jaga petugas security: absen masuk sampai absen pulang (bisa melewati tengah malam).
 */
#[Fillable([
    'security_guard_id', 'work_date', 'check_in_at', 'check_out_at', 'check_in_source', 'check_out_source',
    'check_in_latitude', 'check_in_longitude', 'check_out_latitude', 'check_out_longitude', 'late_minutes', 'note', 'recorded_by_user_id',
])]
class SecurityAttendance extends Model
{
    protected function casts(): array
    {
        return [
            'work_date' => 'immutable_date',
            'check_in_at' => 'immutable_datetime',
            'check_out_at' => 'immutable_datetime',
            'check_in_source' => AttendanceSource::class,
            'check_out_source' => AttendanceSource::class,
            'late_minutes' => 'integer',
        ];
    }

    /**
     * @return BelongsTo<SecurityGuard, $this>
     */
    public function securityGuard(): BelongsTo
    {
        return $this->belongsTo(SecurityGuard::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function recordedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recorded_by_user_id');
    }

    /**
     * Lama jaga dalam menit, null bila belum absen pulang.
     */
    public function workedMinutes(): ?int
    {
        return $this->check_out_at === null ? null : (int) $this->check_in_at->diffInMinutes($this->check_out_at);
    }

    public function durationLabel(): ?string
    {
        $minutes = $this->workedMinutes();

        return $minutes === null ? null : intdiv($minutes, 60).' j '.str_pad((string) ($minutes % 60), 2, '0', STR_PAD_LEFT).' m';
    }
}
