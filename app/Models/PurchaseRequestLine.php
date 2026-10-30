<?php

namespace App\Models;

use App\Enums\PurchaseCategory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['purchase_request_id', 'name', 'specification', 'category', 'quantity', 'unit', 'unit_price', 'total'])]
class PurchaseRequestLine extends Model
{
    protected function casts(): array
    {
        return [
            'category' => PurchaseCategory::class,
            'quantity' => 'decimal:2',
            'unit_price' => 'integer',
            'total' => 'integer',
        ];
    }

    /**
     * @return BelongsTo<PurchaseRequest, $this>
     */
    public function purchaseRequest(): BelongsTo
    {
        return $this->belongsTo(PurchaseRequest::class);
    }
}
