<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Satu baris riwayat tiket perbaikan: siapa, kapan, apa yang dilakukan, dan catatannya.
 */
#[Fillable(['repair_ticket_id', 'user_id', 'actor_name', 'action', 'note'])]
class RepairTicketEvent extends Model
{
    /**
     * @return BelongsTo<RepairTicket, $this>
     */
    public function ticket(): BelongsTo
    {
        return $this->belongsTo(RepairTicket::class, 'repair_ticket_id');
    }
}
