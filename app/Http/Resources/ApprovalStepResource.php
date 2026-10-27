<?php

namespace App\Http\Resources;

use App\Models\ApprovalStep;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin ApprovalStep
 */
class ApprovalStepResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'order' => $this->sort_order,
            'label' => $this->label,
            'approver' => $this->describeApprover(),
            'status' => $this->status->value,
            'status_label' => $this->status->getLabel(),
            'acted_by' => $this->actedBy?->name,
            'acted_at' => $this->acted_at?->toIso8601String(),
            'note' => $this->note,
            'subject' => $this->whenLoaded('approvable', fn (): array => [
                'type' => $this->approvable_type,
                'id' => $this->approvable_id,
                'code' => $this->approvable->code,
                'kind' => $this->approvable->approvalKind()->value,
                'kind_label' => $this->approvable->approvalKind()->getLabel(),
                'requester' => $this->approvable->approvalRequester()->name,
                'summary' => $this->approvable->approvalSummary(),
            ]),
            'request' => $this->when($this->approvable_type === 'employee_request' && $this->relationLoaded('approvable'), fn (): EmployeeRequestResource => new EmployeeRequestResource($this->approvable)),
        ];
    }
}
