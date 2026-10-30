<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['stationery_request_id', 'stationery_item_id', 'quantity', 'issued_quantity'])]
class StationeryRequestLine extends Model
{
    public $timestamps = false;

    protected function casts(): array
    {
        return [
            'quantity' => 'integer',
            'issued_quantity' => 'integer',
        ];
    }

    /**
     * @return BelongsTo<StationeryRequest, $this>
     */
    public function request(): BelongsTo
    {
        return $this->belongsTo(StationeryRequest::class, 'stationery_request_id');
    }

    /**
     * @return BelongsTo<StationeryItem, $this>
     */
    public function item(): BelongsTo
    {
        return $this->belongsTo(StationeryItem::class, 'stationery_item_id');
    }
}
