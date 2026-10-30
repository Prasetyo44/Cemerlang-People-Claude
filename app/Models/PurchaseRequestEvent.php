<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Satu baris riwayat purchase: siapa, kapan, apa yang dilakukan, dan catatannya.
 */
#[Fillable(['purchase_request_id', 'user_id', 'actor_name', 'action', 'note'])]
class PurchaseRequestEvent extends Model
{
    /**
     * @return BelongsTo<PurchaseRequest, $this>
     */
    public function purchaseRequest(): BelongsTo
    {
        return $this->belongsTo(PurchaseRequest::class);
    }
}
