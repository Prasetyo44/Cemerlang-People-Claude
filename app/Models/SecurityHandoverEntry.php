<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Satu baris uraian kegiatan di buku jaga: jam dan apa yang terjadi.
 */
#[Fillable(['security_handover_id', 'occurred_at', 'description', 'note', 'recorded_by_user_id'])]
class SecurityHandoverEntry extends Model
{
    protected function casts(): array
    {
        return [
            'occurred_at' => 'immutable_datetime',
        ];
    }

    /**
     * @return BelongsTo<SecurityHandover, $this>
     */
    public function handover(): BelongsTo
    {
        return $this->belongsTo(SecurityHandover::class, 'security_handover_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function recordedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recorded_by_user_id');
    }
}
