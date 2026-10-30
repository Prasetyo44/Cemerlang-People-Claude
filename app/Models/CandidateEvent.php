<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Satu baris riwayat kandidat: perpindahan tahap beserta catatannya.
 */
#[Fillable(['candidate_id', 'user_id', 'actor_name', 'action', 'note'])]
class CandidateEvent extends Model
{
    /**
     * @return BelongsTo<Candidate, $this>
     */
    public function candidate(): BelongsTo
    {
        return $this->belongsTo(Candidate::class);
    }
}
