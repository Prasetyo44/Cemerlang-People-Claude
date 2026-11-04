<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Satu petugas security dijadwalkan pada satu shift di satu tanggal. Diatur HRD atau Danru.
 */
#[Fillable(['security_guard_id', 'work_date', 'shift_id', 'set_by_user_id'])]
class SecuritySchedule extends Model
{
    protected function casts(): array
    {
        return [
            'work_date' => 'immutable_date',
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
     * @return BelongsTo<Shift, $this>
     */
    public function shift(): BelongsTo
    {
        return $this->belongsTo(Shift::class)->withTrashed();
    }
}
