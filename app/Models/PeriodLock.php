<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Status tutup buku absensi satu bulan. Bulan yang ditutup tidak bisa lagi diubah absensi maupun pengajuannya.
 */
#[Fillable(['month', 'is_closed', 'changed_by_user_id', 'changed_at', 'reason'])]
class PeriodLock extends Model
{
    protected function casts(): array
    {
        return [
            'month' => 'immutable_date',
            'is_closed' => 'boolean',
            'changed_at' => 'immutable_datetime',
        ];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function changedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'changed_by_user_id');
    }

    /**
     * @return HasMany<PeriodLockEvent, $this>
     */
    public function events(): HasMany
    {
        return $this->hasMany(PeriodLockEvent::class)->latest('id');
    }

    public function label(): string
    {
        return $this->month->translatedFormat('F Y');
    }
}
