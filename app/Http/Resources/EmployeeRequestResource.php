<?php

namespace App\Http\Resources;

use App\Models\EmployeeRequest;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin EmployeeRequest
 */
class EmployeeRequestResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'code' => $this->code,
            'kind' => $this->kind->value,
            'kind_label' => $this->kind->getLabel(),
            'leave_type' => $this->leaveType?->name,
            'employee' => $this->whenLoaded('employee', fn (): array => ['id' => $this->employee->id, 'name' => $this->employee->name, 'nik' => $this->employee->nik]),
            'start_date' => $this->start_date->toDateString(),
            'end_date' => $this->end_date->toDateString(),
            'days' => $this->days,
            'reason' => $this->reason,
            'status' => $this->status->value,
            'status_label' => $this->status->getLabel(),
            'correction' => $this->whenLoaded('attendanceCorrection', fn (): ?array => $this->attendanceCorrection === null ? null : [
                'check_in_at' => $this->attendanceCorrection->check_in_at?->toIso8601String(),
                'check_out_at' => $this->attendanceCorrection->check_out_at?->toIso8601String(),
            ]),
            'attachments_count' => $this->whenCounted('attachments'),
            'steps' => ApprovalStepResource::collection($this->whenLoaded('approvalSteps')),
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
