<?php

namespace App\Http\Resources;

use App\Models\Attendance;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Attendance
 */
class AttendanceResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'work_date' => $this->work_date->toDateString(),
            'status' => $this->status->value,
            'status_label' => $this->status->getLabel(),
            'check_in_at' => $this->check_in_at?->toIso8601String(),
            'check_out_at' => $this->check_out_at?->toIso8601String(),
            'check_in_source' => $this->check_in_source?->value,
            'check_out_source' => $this->check_out_source?->value,
            'late_minutes' => $this->late_minutes,
            'note' => $this->note,
        ];
    }
}
