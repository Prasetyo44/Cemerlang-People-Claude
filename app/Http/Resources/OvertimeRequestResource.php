<?php

namespace App\Http\Resources;

use App\Enums\OvertimePayMethod;
use App\Models\OvertimeRequest;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin OvertimeRequest
 */
class OvertimeRequestResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'code' => $this->code,
            'kind' => 'lembur',
            'status' => $this->status->value,
            'status_label' => $this->status->getLabel(),
            'requester' => $this->requester?->name,
            'department' => $this->department?->name,
            'work_date' => $this->work_date->toDateString(),
            'timing' => $this->timing->value,
            'timing_label' => $this->timing->getLabel(),
            'overtime_type' => $this->effectiveType()?->name,
            'is_piecework' => $this->effectiveType()?->pay_method === OvertimePayMethod::PerUnit,
            'unit_label' => $this->effectiveType()?->unit_label,
            'start_at' => $this->start_at->toIso8601String(),
            'end_at' => $this->end_at->toIso8601String(),
            'break_minutes' => $this->break_minutes,
            'work_description' => $this->work_description,
            'location' => $this->location,
            'participants' => OvertimeParticipantResource::collection($this->whenLoaded('participants')),
            'approval_steps' => ApprovalStepResource::collection($this->whenLoaded('approvalSteps')),
        ];
    }
}
