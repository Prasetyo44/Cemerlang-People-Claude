<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Satu baris kartu stok ATK: berapa yang berubah, sisa sesudahnya, dan alasannya.
 */
#[Fillable(['stationery_item_id', 'delta', 'balance', 'reason', 'stationery_request_id', 'user_id'])]
class StationeryMovement extends Model
{
    public const UPDATED_AT = null;

    protected function casts(): array
    {
        return [
            'delta' => 'integer',
            'balance' => 'integer',
        ];
    }

    /**
     * @return BelongsTo<StationeryItem, $this>
     */
    public function item(): BelongsTo
    {
        return $this->belongsTo(StationeryItem::class, 'stationery_item_id');
    }

    /**
     * @return BelongsTo<StationeryRequest, $this>
     */
    public function request(): BelongsTo
    {
        return $this->belongsTo(StationeryRequest::class, 'stationery_request_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
