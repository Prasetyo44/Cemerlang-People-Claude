<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphMany;

/**
 * Satu nota dalam pengajuan reimbursement, dengan foto bukti sebagai lampiran.
 */
#[Fillable(['reimbursement_id', 'expense_date', 'description', 'amount'])]
class ReimbursementItem extends Model
{
    protected function casts(): array
    {
        return [
            'expense_date' => 'immutable_date',
            'amount' => 'integer',
        ];
    }

    /**
     * @return BelongsTo<Reimbursement, $this>
     */
    public function reimbursement(): BelongsTo
    {
        return $this->belongsTo(Reimbursement::class);
    }

    /**
     * @return MorphMany<Attachment, $this>
     */
    public function attachments(): MorphMany
    {
        return $this->morphMany(Attachment::class, 'attachable');
    }
}
