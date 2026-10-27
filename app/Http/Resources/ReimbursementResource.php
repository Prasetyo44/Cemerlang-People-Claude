<?php

namespace App\Http\Resources;

use App\Models\Reimbursement;
use App\Models\ReimbursementItem;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Reimbursement
 */
class ReimbursementResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'code' => $this->code,
            'kind' => 'reimburse',
            'purpose' => $this->purpose,
            'total_amount' => $this->total_amount,
            'status' => $this->status->value,
            'status_label' => $this->status->getLabel(),
            'payment_status' => $this->payment_status?->value,
            'payment_status_label' => $this->payment_status?->getLabel(),
            'paid_on' => $this->paid_on?->toDateString(),
            'submitted_at' => $this->created_at->toIso8601String(),
            'items' => $this->whenLoaded('items', fn () => $this->items->map(fn (ReimbursementItem $item): array => [
                'id' => $item->id,
                'expense_date' => $item->expense_date->toDateString(),
                'description' => $item->description,
                'amount' => $item->amount,
                'receipt_count' => $item->attachments()->count(),
            ])),
            'approval_steps' => ApprovalStepResource::collection($this->whenLoaded('approvalSteps')),
        ];
    }
}
