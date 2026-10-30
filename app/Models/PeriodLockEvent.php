<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Satu baris riwayat tutup/buka periode beserta alasannya.
 */
#[Fillable(['period_lock_id', 'user_id', 'actor_name', 'action', 'note'])]
class PeriodLockEvent extends Model
{
    /**
     * @return BelongsTo<PeriodLock, $this>
     */
    public function periodLock(): BelongsTo
    {
        return $this->belongsTo(PeriodLock::class);
    }
}
